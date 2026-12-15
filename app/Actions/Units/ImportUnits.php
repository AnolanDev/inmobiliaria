<?php

namespace App\Actions\Units;

use App\Enums\UnitStatus;
use App\Enums\UnitType;
use App\Models\Project;
use App\Models\Unit;
use App\Models\UnitPriceChange;
use App\Models\User;
use App\Support\AreaInput;
use App\Support\UnitCsvReader;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Bulk load of units from a CSV (administrators only), all or nothing.
 *
 * preview() reads and validates the file without saving anything; handle()
 * reads and validates the same file again (nothing parsed is kept between
 * the two requests) and creates every unit in one transaction, or none if
 * any row has an error. Each unit gets its first status and its first price
 * in the histories.
 */
class ImportUnits
{
    public function __construct(
        private UnitCsvReader $reader,
        private UnitHistory $history,
    ) {}

    /**
     * @return array{
     *     error: string|null,
     *     rows: list<array{line: int, code: string, type: UnitType|null, area: int|null, price_per_m2: int|null, custom: bool, price: int|null, status: UnitStatus|null, description: string|null, errors: list<string>}>,
     *     count: int,
     *     total: int,
     *     error_count: int
     * }
     */
    public function preview(Project $project, string $path): array
    {
        $file = $this->reader->read($path);

        if ($file['error'] !== null) {
            return ['error' => $file['error'], 'rows' => [], 'count' => 0, 'total' => 0, 'error_count' => 0];
        }

        $existing = $project->units()->pluck('code')->map(fn (string $code): string => Str::lower($code))->flip();
        $seen = [];
        $rows = [];

        foreach ($file['rows'] as $row) {
            $parsed = $this->row($row['line'], $row['cells'], $project);

            if ($parsed['code'] !== '') {
                $key = Str::lower($parsed['code']);

                if ($existing->has($key)) {
                    $parsed['errors'][] = __('The project already has a unit with that code.');
                } elseif (isset($seen[$key])) {
                    $parsed['errors'][] = __('The code is repeated in row :line.', ['line' => $seen[$key]]);
                } else {
                    $seen[$key] = $row['line'];
                }
            }

            $rows[] = $parsed;
        }

        $errorCount = count(array_filter($rows, fn (array $row): bool => $row['errors'] !== []));

        return [
            'error' => null,
            'rows' => $rows,
            'count' => count($rows),
            'total' => array_sum(array_map(fn (array $row): int => $row['price'] ?? 0, $rows)),
            'error_count' => $errorCount,
        ];
    }

    /**
     * @return int how many units were created
     *
     * @throws ValidationException when the file or any row has an error
     */
    public function handle(Project $project, string $path, User $actor): int
    {
        return DB::transaction(function () use ($project, $path, $actor): int {
            // Two loads of the same project wait for each other here.
            $locked = Project::query()->whereKey($project->id)->lockForUpdate()->firstOrFail();
            $preview = $this->preview($locked, $path);

            if ($preview['error'] !== null) {
                throw ValidationException::withMessages(['file' => $preview['error']]);
            }

            if ($preview['error_count'] > 0) {
                throw ValidationException::withMessages(['file' => trans_choice('{1} One row has errors: nothing was loaded.|[2,*] :count rows have errors: nothing was loaded.', $preview['error_count'])]);
            }

            $note = __('CSV bulk load');

            try {
                foreach ($preview['rows'] as $row) {
                    $unit = new Unit;
                    $unit->forceFill([
                        'project_id' => $locked->id,
                        'code' => $row['code'],
                        'type' => $row['type'],
                        'area_m2' => AreaInput::toDecimal((int) $row['area']),
                        'price_per_m2' => $row['price_per_m2'],
                        'price_per_m2_is_custom' => $row['custom'],
                        'price' => $row['price'],
                        'status' => $row['status'],
                        'description' => $row['description'],
                    ])->save();

                    $this->history->status($unit, null, $unit->status, $note, $actor);
                    $this->history->price($unit, UnitPriceChange::SOURCE_CSV_IMPORT, null, $note, $actor);
                }
            } catch (UniqueConstraintViolationException) {
                throw ValidationException::withMessages(['file' => __('Another person created units with the same codes in the meantime: nothing was loaded. Review the file and try again.')]);
            }

            return $preview['count'];
        });
    }

    /**
     * @param  array<string, string>  $cells
     * @return array{line: int, code: string, type: UnitType|null, area: int|null, price_per_m2: int|null, custom: bool, price: int|null, status: UnitStatus|null, description: string|null, errors: list<string>}
     */
    private function row(int $line, array $cells, Project $project): array
    {
        $errors = [];

        $code = UnitInput::code($cells['code'] ?? '');
        $type = UnitType::fromInput($cells['type'] ?? '');
        $area = UnitInput::area($cells['area_m2'] ?? '');
        $pricePerM2 = UnitInput::pricePerM2($cells['price_per_m2'] ?? '', $project);
        $statusInput = $cells['status'] ?? '';
        $status = $statusInput === '' ? UnitStatus::Available : UnitStatus::initialFromInput($statusInput);
        $description = $cells['description'] ?? '';

        foreach ([$code, $area, $pricePerM2] as $result) {
            if ($result['error'] !== null) {
                $errors[] = $result['error'];
            }
        }

        if ($type === null) {
            $errors[] = __('Write the type as lote, casa or apartamento.');
        }

        if ($status === null) {
            $errors[] = __('Write the status as disponible or bloqueado, or leave it empty.');
        }

        if (mb_strlen($description) > UnitInput::DESCRIPTION_MAX_LENGTH) {
            $errors[] = __('The description may have at most :max characters.', ['max' => number_format(UnitInput::DESCRIPTION_MAX_LENGTH, 0, ',', '.')]);
        }

        $price = null;

        if ($area['value'] !== null && $pricePerM2['value'] !== null) {
            $result = UnitInput::price($area['value'], $pricePerM2['value']);
            $price = $result['value'];

            if ($result['error'] !== null) {
                $errors[] = $result['error'];
            }
        }

        return [
            'line' => $line,
            'code' => $code['value'] ?? trim($cells['code'] ?? ''),
            'type' => $type,
            'area' => $area['value'],
            'price_per_m2' => $pricePerM2['value'],
            'custom' => $pricePerM2['custom'],
            'price' => $price,
            'status' => $status,
            'description' => $description === '' ? null : $description,
            'errors' => $errors,
        ];
    }
}
