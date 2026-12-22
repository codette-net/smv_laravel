<?php

namespace App\Imports\Validation;

use App\Enums\CategoryType;
use App\Models\Category;
use App\Models\ImportSource;
use App\Models\ImportTaxonomyMapping;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;

class TaxonomyResolver
{
    public function resolve(ImportSource $source, CategoryType $type, mixed $value): array
    {
        $value = Str::squish((string) $value);
        if ($value === '') {
            return ['unresolved' => false];
        }

        $aliases = $this->aliases($source, $type, $value);
        if ($aliases->isNotEmpty()) {
            $category = $aliases->count() === 1 ? $aliases->first()->category : null;

            return $category?->type === $type
                ? ['category' => $category, 'source_value' => $value, 'explicit' => true]
                : ['unresolved' => true, 'source_value' => $value];
        }

        $matches = $this->matches($type, $value);
        if ($matches->count() === 1) {
            return ['category' => $matches->first(), 'source_value' => $value, 'explicit' => false];
        }

        return ['unresolved' => true, 'source_value' => $value];
    }

    public function proposal(ImportSource $source, CategoryType $type, string $value): string
    {
        $proposals = config('imports.taxonomy_proposals', []);
        $sourceKey = $source->endpoint_url === 'https://www.vnom.nl/feeds/jobs.xml' ? 'vnom' : $source->slug;

        return $proposals[$sourceKey][$type->value][ImportTaxonomyMapping::key($value)] ?? Str::squish($value);
    }

    public function aliases(ImportSource $source, CategoryType $type, string $value): Collection
    {
        return ImportTaxonomyMapping::query()
            ->where('import_source_id', $source->id)
            ->where('category_type', $type)
            ->with('category')->get()
            ->filter(fn (ImportTaxonomyMapping $mapping): bool => ImportTaxonomyMapping::key($mapping->source_value) === ImportTaxonomyMapping::key($value));
    }

    public function matches(CategoryType $type, string $value, bool $includingArchived = false): Collection
    {
        $key = ImportTaxonomyMapping::key($value);
        // Keep comparison signs and other significant punctuation in source aliases.
        $slug = preg_match('/^[\pL\pN\s_-]+$/u', $value) ? Str::slug($value) : null;

        return Category::query()->withTrashed($includingArchived)->where('type', $type)->get()
            ->filter(fn (Category $category): bool => ImportTaxonomyMapping::key($category->name) === $key
                || $category->slug === $key || ($slug !== null && $category->slug === $slug));
    }
}
