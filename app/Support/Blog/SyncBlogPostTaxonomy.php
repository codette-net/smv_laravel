<?php

namespace App\Support\Blog;

use App\Enums\CategoryType;
use App\Models\BlogPost;
use App\Models\Category;
use Illuminate\Support\Arr;

class SyncBlogPostTaxonomy
{
    /** @param array<int, int|string>|int|string|null $categoryIds */
    public function __invoke(BlogPost $blogPost, CategoryType $type, array|int|string|null $categoryIds): void
    {
        $selectedIds = Category::query()
            ->where('type', $type->value)
            ->whereKey(Arr::wrap($categoryIds))
            ->pluck('id')
            ->all();
        $currentIds = $blogPost->categories()
            ->where('type', $type->value)
            ->pluck('categories.id')
            ->all();

        $blogPost->categories()->detach(array_diff($currentIds, $selectedIds));
        $blogPost->categories()->syncWithoutDetaching($selectedIds);
    }
}
