<?php

use App\Actions\Units\ImportUnits;
use App\Models\Project;
use App\Models\Unit;
use App\Support\AreaInput;
use App\Support\Format;
use App\Support\UnitCsvReader;
use App\Support\UnitCsvTemplate;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Symfony\Component\HttpFoundation\StreamedResponse;

/*
 * Load units from a CSV (administrators only), all or nothing. Only the
 * uploaded temporary file is kept between requests: the preview reads and
 * validates it on every render, and confirming reads and validates it once
 * more before creating anything. The preview shows, before confirming, how
 * many units would be created and the sum of their prices.
 */
new class extends Component {
    use WithFileUploads;

    public const PREVIEW_PAGE_SIZE = 50;

    public Project $project;

    public ?TemporaryUploadedFile $file = null;

    public int $previewPage = 1;

    public function mount(Project $project): void
    {
        $this->authorize('import', Unit::class);
        $this->project = $project;
    }

    public function updatedFile(): void
    {
        $this->authorize('import', Unit::class);
        $this->previewPage = 1;

        $this->validate(['file' => ['required', 'file', 'extensions:csv,txt', 'max:'.(UnitCsvReader::MAX_BYTES / 1024)]], [
            'file.extensions' => __('Choose a .csv file.'),
            'file.max' => __('The file must weigh at most 1 MB.'),
        ]);
    }

    public function showPreviewPage(int $page): void
    {
        $this->authorize('import', Unit::class);
        $this->previewPage = max(1, min($page, $this->lastPreviewPage()));
    }

    public function import(ImportUnits $importUnits): void
    {
        $this->authorize('import', Unit::class);

        $file = $this->file;

        if ($file === null) {
            $this->addError('file', __('Choose a .csv file.'));

            return;
        }

        $this->updatedFile();

        $created = $importUnits->handle($this->project, (string) $file->getRealPath(), Auth::user() ?? abort(403));
        $file->delete();
        $this->file = null;

        session()->flash('status', trans_choice('{1} One unit was created.|[2,*] :count units were created.', $created));

        $this->redirectRoute('units.index', ['project' => $this->project], navigate: true);
    }

    public function discard(): void
    {
        $this->authorize('import', Unit::class);
        $this->file?->delete();
        $this->reset('file', 'previewPage');
        $this->resetErrorBag();
    }

    public function downloadTemplate(): StreamedResponse
    {
        $this->authorize('import', Unit::class);

        return response()->streamDownload(function (): void {
            echo UnitCsvTemplate::contents();
        }, 'plantilla-unidades.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * The file read and validated again on every render; null until a file is chosen.
     *
     * @return array{error: string|null, rows: list<array<string, mixed>>, count: int, total: int, error_count: int}|null
     */
    #[Computed]
    public function preview(): ?array
    {
        if ($this->file === null || $this->getErrorBag()->has('file')) {
            return null;
        }

        return app(ImportUnits::class)->preview($this->project, (string) $this->file->getRealPath());
    }

    /**
     * @return list<array<string, mixed>>
     */
    #[Computed]
    public function previewRows(): array
    {
        return array_slice($this->preview['rows'] ?? [], ($this->previewPage - 1) * self::PREVIEW_PAGE_SIZE, self::PREVIEW_PAGE_SIZE);
    }

    public function lastPreviewPage(): int
    {
        return max(1, (int) ceil(count($this->preview['rows'] ?? []) / self::PREVIEW_PAGE_SIZE));
    }

    public function render(): View
    {
        return $this->view()->title(__('Load units of :project', ['project' => $this->project->name]));
    }
}; ?>

<section class="w-full space-y-6">
    <div>
        <flux:breadcrumbs class="mb-2">
            <flux:breadcrumbs.item :href="route('projects.show', $project)" wire:navigate>{{ $project->name }}</flux:breadcrumbs.item>
            <flux:breadcrumbs.item :href="route('units.index', $project)" wire:navigate>{{ __('Units') }}</flux:breadcrumbs.item>
            <flux:breadcrumbs.item>{{ __('Load from CSV') }}</flux:breadcrumbs.item>
        </flux:breadcrumbs>
        <flux:heading size="xl" level="1">{{ __('Load units from a CSV') }}</flux:heading>
        <flux:subheading>{{ __('Up to :max units per file. If any row has an error, nothing is loaded.', ['max' => number_format(UnitCsvReader::MAX_ROWS, 0, ',', '.')]) }}</flux:subheading>
    </div>

    <div class="space-y-2 rounded-lg border border-zinc-200 p-4 text-sm dark:border-zinc-700">
        <flux:text>{{ __('Columns: code, type, area_m2 (required); price_per_m2, status, description (optional). The price is not written: it is calculated.') }}</flux:text>
        <flux:text>{{ __('Area with a decimal comma (212,35). Value per m² in whole pesos, with or without thousands dots; empty, the project\'s reference value (:value).', ['value' => $project->reference_price_per_m2 === null ? __('none') : Format::money($project->reference_price_per_m2)]) }}</flux:text>
        <flux:text>{{ __('Separator ";" or ",". Saved from Excel as "CSV UTF-8" or "CSV (delimitado por comas)": both work.') }}</flux:text>
        <flux:button size="sm" icon="arrow-down-tray" wire:click="downloadTemplate" data-test="download-template-button">{{ __('Download the template') }}</flux:button>
    </div>

    @if ($file === null || $errors->has('file'))
        <flux:input type="file" wire:model="file" :label="__('CSV file')" accept=".csv,text/csv" data-test="csv-file-input" />
    @endif

    <div wire:loading wire:target="file">
        <flux:text>{{ __('Reading the file…') }}</flux:text>
    </div>

    @if ($this->preview !== null)
        @php($preview = $this->preview)

        @if ($preview['error'] !== null)
            <flux:callout variant="danger" icon="exclamation-triangle" :heading="$preview['error']" data-test="file-error" />
            <flux:button wire:click="discard">{{ __('Choose another file') }}</flux:button>
        @else
            <div class="flex flex-wrap items-center justify-between gap-4" data-test="import-summary">
                <div>
                    <flux:heading size="lg">
                        {{ trans_choice('{1} One unit to create|[2,*] :count units to create', $preview['count']) }}
                        · {{ __('Sum of prices: :total', ['total' => Format::money($preview['total'])]) }}
                    </flux:heading>
                    @if ($preview['error_count'] > 0)
                        <flux:text class="text-red-600 dark:text-red-400">
                            {{ trans_choice('{1} One row has errors: fix the file and choose it again.|[2,*] :count rows have errors: fix the file and choose it again.', $preview['error_count']) }}
                        </flux:text>
                    @endif
                </div>

                <div class="flex gap-2">
                    <flux:button variant="ghost" wire:click="discard">{{ __('Choose another file') }}</flux:button>
                    @if ($preview['error_count'] === 0)
                        <flux:button
                            variant="primary"
                            wire:click="import"
                            wire:confirm="{{ trans_choice('{1} Create one unit?|[2,*] Create :count units?', $preview['count']) }}"
                            data-test="confirm-import-button"
                        >{{ __('Create the units') }}</flux:button>
                    @endif
                </div>
            </div>

            <flux:table>
                <flux:table.columns>
                    <flux:table.column>{{ __('Row') }}</flux:table.column>
                    <flux:table.column>{{ __('Code') }}</flux:table.column>
                    <flux:table.column>{{ __('Type') }}</flux:table.column>
                    <flux:table.column align="end">{{ __('Area') }}</flux:table.column>
                    <flux:table.column align="end">{{ __('Value per m²') }}</flux:table.column>
                    <flux:table.column align="end">{{ __('Price') }}</flux:table.column>
                    <flux:table.column>{{ __('Status') }}</flux:table.column>
                    <flux:table.column>{{ __('Errors') }}</flux:table.column>
                </flux:table.columns>
                <flux:table.rows>
                    @foreach ($this->previewRows as $row)
                        <flux:table.row :key="'line-'.$row['line']">
                            <flux:table.cell>{{ $row['line'] }}</flux:table.cell>
                            <flux:table.cell variant="strong">{{ $row['code'] }}</flux:table.cell>
                            <flux:table.cell>{{ $row['type']?->label() ?? '—' }}</flux:table.cell>
                            <flux:table.cell align="end">{{ $row['area'] === null ? '—' : Format::area(AreaInput::toDecimal($row['area'])) }}</flux:table.cell>
                            <flux:table.cell align="end">
                                {{ $row['price_per_m2'] === null ? '—' : Format::money($row['price_per_m2']) }}
                                @if ($row['custom'])
                                    <flux:badge size="sm" color="blue" class="ms-1">{{ __('Custom') }}</flux:badge>
                                @endif
                            </flux:table.cell>
                            <flux:table.cell align="end">{{ $row['price'] === null ? '—' : Format::money($row['price']) }}</flux:table.cell>
                            <flux:table.cell>{{ $row['status']?->label() ?? '—' }}</flux:table.cell>
                            <flux:table.cell class="text-red-600 dark:text-red-400">
                                @foreach ($row['errors'] as $error)
                                    <div class="whitespace-normal">{{ $error }}</div>
                                @endforeach
                            </flux:table.cell>
                        </flux:table.row>
                    @endforeach
                </flux:table.rows>
            </flux:table>

            @if ($this->lastPreviewPage() > 1)
                <div class="flex items-center justify-end gap-2" data-test="preview-pages">
                    <flux:button size="sm" icon="chevron-left" wire:click="showPreviewPage({{ $previewPage - 1 }})" :disabled="$previewPage === 1" :aria-label="__('Previous')" />
                    <flux:text>{{ __('Page :page of :last', ['page' => $previewPage, 'last' => $this->lastPreviewPage()]) }}</flux:text>
                    <flux:button size="sm" icon="chevron-right" wire:click="showPreviewPage({{ $previewPage + 1 }})" :disabled="$previewPage === $this->lastPreviewPage()" :aria-label="__('Next')" />
                </div>
            @endif
        @endif
    @endif
</section>
