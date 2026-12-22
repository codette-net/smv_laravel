<?php

namespace App\Http\Controllers;

use App\Enums\CategoryType;
use App\Models\BlogPost;
use App\Models\Category;
use App\Support\Seo\SocialImage;
use App\Support\Seo\StructuredData;
use App\Support\Vacancies\RelevantVacancies;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Spatie\Tags\Tag;

class BlogPostController extends Controller
{
    public function index(Request $request): View
    {
        $categorySlug = $this->querySlug($request, 'categorie');
        $tagSlug = $this->querySlug($request, 'tag');
        $sort = in_array($request->query('sort'), ['nieuwste', 'oudste'], true)
            ? $request->query('sort')
            : 'nieuwste';
        $category = $categorySlug === '' ? null : Category::query()
            ->where('type', CategoryType::blog_category->value)
            ->where('slug', $categorySlug)
            ->first();
        $tag = $tagSlug === '' ? null : Tag::query()
            ->where('type', 'blog')
            ->where('slug->'.Tag::getLocale(), $tagSlug)
            ->orderBy('id')
            ->first();
        $hasDiscoveryFilters = $categorySlug !== '' || $tagSlug !== '' || $sort !== 'nieuwste';
        $page = max(1, $request->integer('page', 1));
        $query = $this->publicPosts($sort)
            ->when($categorySlug !== '', fn ($query) => $category === null
                ? $query->whereRaw('1 = 0')
                : $query->whereHas('categories', fn ($query) => $query
                    ->whereKey($category->getKey())
                    ->where('type', CategoryType::blog_category->value)))
            ->when($tagSlug !== '', fn ($query) => $tag === null
                ? $query->whereRaw('1 = 0')
                : $query->whereHas('tags', fn ($query) => $query
                    ->whereKey($tag->getKey())
                    ->where('type', 'blog')));

        $featuredPost = null;

        if (! $hasDiscoveryFilters) {
            $latestPost = $this->publicPosts()->first();

            if ($latestPost !== null) {
                $query->whereKeyNot($latestPost->getKey());
                $featuredPost = $page === 1 ? $latestPost : null;
            }
        }

        $posts = $query->paginate(12)->withQueryString();
        abort_if(! $hasDiscoveryFilters && $posts->currentPage() > $posts->lastPage(), 404);
        $categories = Category::query()
            ->where('type', CategoryType::blog_category->value)
            ->whereHas('blogPosts', fn ($query) => $query->publiclyVisible())
            ->orderBy('name')
            ->orderBy('id')
            ->get(['id', 'name', 'slug']);
        $tags = Tag::query()
            ->where('type', 'blog')
            ->whereIn('id', BlogPost::query()
                ->publiclyVisible()
                ->join('taggables', function ($join): void {
                    $join->on('blog_posts.id', '=', 'taggables.taggable_id')
                        ->where('taggables.taggable_type', BlogPost::class);
                })
                ->select('taggables.tag_id'))
            ->orderBy('name')
            ->orderBy('id')
            ->get()
            ->unique(fn (Tag $tag): string => (string) $tag->slug)
            ->values();

        return view('blog.index', [
            'categories' => $categories,
            'categorySlug' => $categorySlug,
            'featuredPost' => $featuredPost,
            'posts' => $posts,
            'sort' => $sort,
            'tagSlug' => $tagSlug,
            'tags' => $tags,
            'canonical' => $hasDiscoveryFilters
                ? route('blog.index')
                : $this->paginationCanonical('blog.index', [], $posts->currentPage()),
            'robots' => $hasDiscoveryFilters ? 'noindex, follow' : 'index, follow',
        ]);
    }

    public function show(BlogPost $blogPost, Request $request, RelevantVacancies $relevantVacancies): View
    {
        abort_unless(BlogPost::query()->publiclyVisible()->whereKey($blogPost->getKey())->exists(), 404);

        $blogPost->load([
            'media',
            'categories' => fn ($query) => $query->where('type', CategoryType::blog_category->value),
            'functionAreas',
            'sectors',
            'tags' => fn ($query) => $query->where('type', 'blog'),
        ]);
        $description = StructuredData::plainText($blogPost->excerpt) ?: StructuredData::plainText($blogPost->content);
        $featuredImage = $blogPost->publicFeaturedImageUrl();

        return view('blog.show', [
            'blogPost' => $blogPost,
            'featuredImageUrl' => $featuredImage,
            'metaDescription' => Str::limit($description ?: 'Lees '.$blogPost->title.' op Sales en Marketing Vacatures.', 155),
            'socialImage' => SocialImage::forPage(
                SocialImage::mediaUrl($featuredImage, $blogPost->getFirstMedia('featured')),
                'Uitgelichte afbeelding bij '.$blogPost->title,
            ),
            'structuredData' => StructuredData::blogPosting($blogPost),
            'relatedVacancies' => $relevantVacancies->forBlogPost($blogPost, $request->user()),
            'relatedCompanies' => $blogPost->companies()
                ->publiclyVisible()
                ->withSavedStateFor(auth()->user())
                ->with([
                    'media',
                    'categories' => fn ($query) => $query->where('type', CategoryType::company_category->value),
                ])
                ->withCount([
                    'vacancies as public_vacancies_count' => fn ($query) => $query->publiclyVisible(),
                ])
                ->orderBy('name')
                ->limit(3)
                ->get(),
        ]);
    }

    public function category(Category $blogCategory): View
    {
        $posts = $this->publicPosts()
            ->whereHas('categories', fn ($query) => $query->whereKey($blogCategory->getKey()))
            ->paginate(12);

        abort_if($posts->total() === 0 || $posts->currentPage() > $posts->lastPage(), 404);

        return view('blog.archive', [
            'posts' => $posts,
            'eyebrow' => 'Categorie',
            'heading' => $blogCategory->name,
            'metaDescription' => 'Artikelen in de categorie '.$blogCategory->name.'.',
            'canonical' => $this->paginationCanonical(
                'blog.categories.show',
                ['blogCategory' => $blogCategory->slug],
                $posts->currentPage(),
            ),
        ]);
    }

    public function tag(Tag $blogTag): View
    {
        $posts = $this->publicPosts()
            ->whereHas('tags', fn ($query) => $query->whereKey($blogTag->getKey())->where('type', 'blog'))
            ->paginate(12);

        abort_if($posts->total() === 0 || $posts->currentPage() > $posts->lastPage(), 404);

        return view('blog.archive', [
            'posts' => $posts,
            'eyebrow' => 'Tag',
            'heading' => $blogTag->name,
            'metaDescription' => 'Artikelen met de tag '.$blogTag->name.'.',
            'canonical' => $this->paginationCanonical(
                'blog.tags.show',
                ['blogTag' => $blogTag->slug],
                $posts->currentPage(),
            ),
        ]);
    }

    private function publicPosts(string $sort = 'nieuwste')
    {
        $query = BlogPost::query()
            ->publiclyVisible()
            ->with([
                'media',
                'categories' => fn ($query) => $query->where('type', CategoryType::blog_category->value),
                'tags' => fn ($query) => $query->where('type', 'blog'),
            ]);

        return $sort === 'oudste'
            ? $query->orderBy('published_at')->orderBy('id')
            : $query->orderByDesc('published_at')->orderByDesc('id');
    }

    private function querySlug(Request $request, string $key): string
    {
        $value = $request->query($key);

        return is_string($value) ? Str::limit(Str::slug($value), 100, '') : '';
    }

    /** @param array<string, string> $parameters */
    private function paginationCanonical(string $routeName, array $parameters, int $page): string
    {
        return route($routeName, [
            ...$parameters,
            ...($page > 1 ? ['page' => $page] : []),
        ]);
    }
}
