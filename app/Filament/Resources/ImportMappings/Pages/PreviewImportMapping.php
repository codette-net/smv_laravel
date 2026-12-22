<?php

namespace App\Filament\Resources\ImportMappings\Pages;

use App\Enums\CategoryType;
use App\Filament\Resources\ImportMappings\ImportMappingResource;
use App\Imports\Preview\ImportPreview;
use App\Imports\Validation\ApproveTaxonomyMapping;
use App\Imports\Validation\TaxonomyResolver;
use App\Models\Category;
use App\Models\ImportTaxonomyMapping;
use Filament\Actions\Action;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Enums\Width;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

class PreviewImportMapping extends ViewRecord
{
    protected static string $resource = ImportMappingResource::class;

    protected Width|string|null $maxContentWidth = Width::Full;

    #[Locked]
    public array $preview = [];

    public string $filter = 'Alles';

    public ?string $error = null;

    public string $resolutionType = 'function_area';

    public string $resolutionValue = '';

    public ?int $resolutionCategoryId = null;

    public string $resolutionName = '';

    public function mount(int|string $record): void
    {
        parent::mount($record);
        $this->refreshPreview();
    }

    public function refreshPreview(): void
    {
        try {
            $preview = app(ImportPreview::class)->build($this->record->importSource, $this->record->load('fields'), 25);
            $this->preview = [
                'counts' => $preview['counts'],
                'records' => collect($preview['records'])->map(fn ($record): array => [
                    'position' => $record->position,
                    'status' => $record->status(),
                    'can_import' => $record->result->canContinue() && $record->outcome->canImport(),
                    'data' => $record->result->data->toArray(),
                    'warnings' => $record->result->warnings,
                    'errors' => $record->result->errors,
                    'validation_warnings' => $record->outcome->warnings,
                    'validation_errors' => $record->outcome->errors,
                    'unresolved' => $record->outcome->unresolved,
                    'resolved' => $record->outcome->resolved,
                    'provenance' => $record->provenance,
                    'source' => $record->source,
                ])->all(),
            ];
            $this->error = null;
        } catch (\Throwable $exception) {
            $this->preview = ['counts' => [], 'records' => []];
            $this->error = 'De preview kon niet veilig worden gelezen. Controleer bron, recordpad, selectieregels en mapping.';
        }
    }

    public function saveTaxonomyMapping(): void
    {
        Gate::authorize('update', $this->record);
        $this->storeTaxonomyMapping();
    }

    public function createTaxonomyCategory(): void
    {
        Gate::authorize('update', $this->record);
        Gate::authorize('createFromImport', Category::class);
        $this->validate(['resolutionName' => 'required|string|max:255']);
        $this->storeTaxonomyMapping($this->resolutionName);
    }

    private function storeTaxonomyMapping(?string $name = null): void
    {
        $this->validate(['resolutionValue' => 'required|string|max:255']);
        $type = CategoryType::tryFrom($this->resolutionType);
        if ($type === null || ! in_array($type->value, ['employment_type', 'workplace', 'sector', 'function_area', 'experience', 'qualification'], true)) {
            throw ValidationException::withMessages(['resolutionValue' => 'Kies een geldig vacaturetaxonomietype.']);
        }

        app(ApproveTaxonomyMapping::class)->save($this->record->importSource, $type, $this->resolutionValue, $this->resolutionCategoryId, $name);
        $this->resolutionValue = '';
        $this->resolutionCategoryId = null;
        $this->resolutionName = '';
        $this->refreshPreview();
    }

    public function categoriesForResolution(): array
    {
        return Category::query()->where('type', $this->resolutionType)->orderBy('name')->pluck('name', 'id')->all();
    }

    public function prepareTaxonomyResolution(string $type, string $value): void
    {
        if (CategoryType::tryFrom($type) === null || blank($value)) {
            return;
        }

        $this->resolutionType = $type;
        $this->resolutionValue = $value;
        $type = CategoryType::from($type);
        $resolver = app(TaxonomyResolver::class);
        $this->resolutionName = $resolver->proposal($this->record->importSource, $type, $value);
        $matches = $resolver->matches($type, $this->resolutionName);
        $this->resolutionCategoryId = $matches->count() === 1 ? $matches->first()->id : null;
    }

    public function unresolvedTaxonomies(): array
    {
        $resolver = app(TaxonomyResolver::class);

        return collect($this->preview['records'] ?? [])->pluck('unresolved')->collapse()
            ->where('code', 'taxonomy_unresolved')
            ->unique(fn (array $issue): string => $issue['field'].':'.ImportTaxonomyMapping::key((string) $issue['source_value']))
            ->map(function (array $issue) use ($resolver): array {
                $type = CategoryType::from(str($issue['field'])->after('taxonomy.')->toString());
                $proposal = $resolver->proposal($this->record->importSource, $type, (string) $issue['source_value']);

                return [...$issue, 'type' => $type->value, 'label' => $type->getLabel(), 'proposal' => $proposal,
                    'existing' => $resolver->matches($type, $proposal)->pluck('name')->implode(', ')];
            })->all();
    }

    protected function getHeaderActions(): array
    {
        return [Action::make('refresh')->label('Preview vernieuwen')->action('refreshPreview')];
    }

    public function getView(): string
    {
        return 'filament.import-mappings.preview';
    }
}
