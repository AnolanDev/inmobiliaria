<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Loads Colombia's departments and municipalities from DIVIPOLA (DANE),
     * public reference data, not personal data: see database/data/README.md.
     * It is a migration, not a seeder, so every environment (local, tests,
     * CI and production) has the same rows without an extra step.
     */
    public function up(): void
    {
        $countryId = DB::table('countries')->insertGetId(['code' => 'CO', 'name' => 'Colombia']);

        $departmentIds = [];
        $municipalities = [];

        foreach ($this->rows() as $row) {
            if (! isset($departmentIds[$row['department_code']])) {
                $departmentIds[$row['department_code']] = DB::table('departments')->insertGetId([
                    'country_id' => $countryId,
                    'code' => $row['department_code'],
                    'name' => $row['department_name'],
                ]);
            }

            $municipalities[] = [
                'department_id' => $departmentIds[$row['department_code']],
                'code' => $row['municipality_code'],
                'name' => $row['municipality_name'],
                'latitude' => $row['latitude'] === '' ? null : $row['latitude'],
                'longitude' => $row['longitude'] === '' ? null : $row['longitude'],
            ];
        }

        foreach (array_chunk($municipalities, 200) as $chunk) {
            DB::table('municipalities')->insert($chunk);
        }
    }

    public function down(): void
    {
        $countryId = DB::table('countries')->where('code', 'CO')->value('id');
        $departmentIds = DB::table('departments')->where('country_id', $countryId)->pluck('id');

        DB::table('municipalities')->whereIn('department_id', $departmentIds)->delete();
        DB::table('departments')->whereIn('id', $departmentIds)->delete();
        DB::table('countries')->where('id', $countryId)->delete();
    }

    /**
     * @return list<array{department_code: string, department_name: string, municipality_code: string, municipality_name: string, latitude: string, longitude: string}>
     */
    private function rows(): array
    {
        $file = new SplFileObject(database_path('data/divipola.csv'));
        $file->setFlags(SplFileObject::READ_CSV | SplFileObject::SKIP_EMPTY | SplFileObject::READ_AHEAD);
        $file->setCsvControl(',', '"', '');

        $rows = [];
        $header = null;

        foreach ($file as $line) {
            /** @var list<string> $line */
            if ($header === null) {
                $header = $line;

                continue;
            }

            /** @var array{department_code: string, department_name: string, municipality_code: string, municipality_name: string, latitude: string, longitude: string} $row */
            $row = array_combine($header, $line);
            $rows[] = $row;
        }

        return $rows;
    }
};
