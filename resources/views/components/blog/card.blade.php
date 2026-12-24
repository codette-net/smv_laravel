@props(['post', 'featured' => false])

@php($imageUrl = $post->publicFeaturedImageUrl())

<article
    @class([
        'h-full overflow-hidden rounded-xl border border-slate-200 bg-white public-site-surface-editorial shadow-md transition hover:border-blue-300 hover:shadow-lg',
        'flex flex-col' => ! $featured,
        'grid md:grid-cols-[minmax(0,1.05fr)_minmax(0,1fr)]' => $featured && $imageUrl,
        'flex flex-col' => $featured && ! $imageUrl,
    ])
    data-blog-card
    @if ($featured) data-blog-featured @endif
>
    @if ($imageUrl)
        <a class="block overflow-hidden focus-visible:outline-2 focus-visible:outline-inset focus-visible:outline-blue-600" href="{{ route('blog.show', $post) }}" aria-label="Lees {{ $post->title }}">
        <img @class([
            'w-full object-cover',
            'h-48' => ! $featured,
            'aspect-[16/9] h-full min-h-56' => $featured,
        ]) src="{{ $imageUrl }}" alt="" loading="lazy">
        </a>
    @endif
    <div @class(['flex grow flex-col p-6', 'justify-center sm:p-8' => $featured])>
        @if ($post->published_at)
            <time class="text-sm text-slate-500" datetime="{{ $post->published_at->toDateString() }}">{{ $post->published_at->translatedFormat('j F Y') }}</time>
        @endif
        @if ($post->categories->isNotEmpty() || $post->tags->where('type', 'blog')->isNotEmpty())
            <div class="mt-3 flex flex-wrap gap-2 text-xs font-semibold" data-blog-card-taxonomies>
                @foreach ($post->categories->take(2) as $category)
                    <a class="rounded-full bg-blue-50 px-2.5 py-1 text-blue-700 transition hover:bg-blue-100 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600 focus-visible:outline-blue-600 border border-blue-600/30" href="{{ route('blog.categories.show', ['blogCategory' => $category->slug]) }}">{{ $category->name }}</a>
                @endforeach
                @foreach ($post->tags->where('type', 'blog')->take(3) as $tag)
                    <a class="rounded-full bg-slate-100 px-2.5 py-1 text-slate-600 transition hover:bg-slate-200 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600 border border-blue-600/30" href="{{ route('blog.tags.show', ['blogTag' => $tag->slug]) }}">#{{ $tag->name }}</a>
                @endforeach
            </div>
        @endif
        <h2 @class(['mt-3 font-bold text-slate-900', 'text-xl' => ! $featured, 'text-2xl sm:text-3xl' => $featured])>
            <a class="transition hover:text-blue-700 focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-blue-600" href="{{ route('blog.show', $post) }}">{{ $post->title }}</a>
        </h2>
        @if ($excerpt = \App\Support\Seo\StructuredData::plainText($post->excerpt ?: $post->content))
            <p class="mt-3 leading-6 text-slate-600">{{ Str::limit($excerpt, 180) }}</p>
        @endif
        <a class="mt-5 inline-flex w-fit items-center justify-center rounded-lg border border-blue-600 px-4 py-2 font-semibold text-blue-700 transition hover:bg-blue-50 hover:text-blue-800 focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-blue-600" href="{{ route('blog.show', $post) }}">Lees artikel</a>
    </div>
</article>
