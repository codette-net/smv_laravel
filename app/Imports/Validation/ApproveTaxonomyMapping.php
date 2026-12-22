<?php

namespace App\Imports\Validation;

use App\Enums\CategoryType;
use App\Models\Category;
use App\Models\ImportSource;
use App\Models\ImportTaxonomyMapping;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ApproveTaxonomyMapping
{
    public function __construct(private readonly TaxonomyResolver $resolver) {}

    public function save(ImportSource $source, CategoryType $type, string $value, ?int $categoryId, ?string $name = null): void
    {
        DB::transaction(function () use ($source, $type, $value, $categoryId, $name): void {
            ImportSource::query()->lockForUpdate()->findOrFail($source->id);
            $aliases = $this->resolver->aliases($source, $type, $value);
            if ($aliases->count() > 1) {
                throw ValidationException::withMessages(['resolutionValue' => 'Er zijn meerdere bestaande koppelingen voor deze bronwaarde.']);
            }

            $category = $name === null
                ? Category::query()->where('type', $type)->find($categoryId)
                : $this->categoryForName($type, Str::squish($name));
            if ($category === null) {
                throw ValidationException::withMessages(['resolutionCategoryId' => 'Kies een categorie van hetzelfde taxonomietype.']);
            }

            ($aliases->first() ?? new ImportTaxonomyMapping)->fill([
                'import_source_id' => $source->id,
                'category_type' => $type,
                'source_value' => $value,
                'category_id' => $category->id,
            ])->save();
        }, 3);
    }

    private function categoryForName(CategoryType $type, string $name): Category
    {
        $slug = Str::slug($name);
        $matches = $this->resolver->matches($type, $name, includingArchived: true);
        if ($slug === '' || $matches->count() > 1 || $matches->first()?->trashed()) {
            throw ValidationException::withMessages(['resolutionName' => 'Kies een unieke naam of koppel een bestaande actieve categorie.']);
        }

        // Use the canonical unique key without generating a suffixed duplicate on a race.
        $category = $matches->first() ?? Category::withoutEvents(fn () => Category::withTrashed()->createOrFirst(
            ['type' => $type->value, 'slug' => $slug], ['name' => $name],
        ));
        if ($category->trashed()) {
            throw ValidationException::withMessages(['resolutionName' => 'Deze categorie is gearchiveerd.']);
        }

        return $category;
    }
}
