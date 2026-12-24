@props([
    'vacancy',
    'detailUrl' => null,
])

@php
    $tier = $vacancy->listing_tier
        ?? ($vacancy->isEffectivelyFeatured() ? 'featured' : 'standard');

    $isFeatured = $tier === 'featured';
    $isPremium = $tier === 'premium';

    ['url' => $imageUrl, 'isLogo' => $imageIsLogo] = $vacancy->cardImage();
    $detailUrl ??= route('vacancies.show', $vacancy);

    $salary = $vacancy->compensationSummary();

    $isNew = $vacancy->published_at
        && $vacancy->published_at->gte(now()->subDays(7));
    $metadataCategories = $vacancy->categories->take(2);
    $badgeVariant = fn ($category) => match ($category->type) {
        \App\Enums\CategoryType::employment_type => 'employment',
        \App\Enums\CategoryType::workplace => 'workplace',
        \App\Enums\CategoryType::sector => 'sector',
        \App\Enums\CategoryType::function_area => 'function',
        \App\Enums\CategoryType::experience => 'experience',
        default => 'neutral',
    };
@endphp

<article
    data-related-vacancy-card
    data-card-tier="{{ $tier }}"
    @class([
        'relative min-w-0 overflow-hidden rounded-xl border bg-white shadow-xs transition duration-150 hover:border-blue-300 hover:shadow-md',
        'border-slate-200' => $tier === 'standard',
        'border-blue-300/70 bg-blue-50/50' => $isFeatured,
        'border-blue-300 bg-gradient-to-r from-blue-50 via-white to-blue-100 ring-1 ring-blue-100' => $isPremium,
    ])
>
    @if ($isPremium)
        <div class="absolute inset-y-3 left-0 w-1 rounded-r-full bg-blue-500"></div>
    @endif

    <div class="flex min-h-36 items-stretch gap-4 p-4 pl-3 sm:gap-5 sm:p-5 sm:pl-3">
        <a class="flex size-20 shrink-0 items-center justify-center self-center overflow-hidden rounded-lg border border-slate-200 bg-white sm:size-24"
           href="{{ $detailUrl }}" tabindex="-1" aria-hidden="true" data-related-vacancy-media>
            @if ($imageUrl)
                <img class="h-full w-full {{ $imageIsLogo ? 'object-contain p-1' : 'object-cover' }}"
                     src="{{ $imageUrl }}" alt="" loading="lazy">
            @else
                <span class="text-2xl font-bold text-slate-300">
                    {{ Str::upper(Str::substr($vacancy->company->name, 0, 1)) }}
                </span>
            @endif
        </a>

        <div class="flex min-w-0 grow flex-col justify-end">
            <a class="transition focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600"
               href="{{ $detailUrl }}">
                @if ($isFeatured || $isPremium || $isNew)
                    <div class="mb-2 flex flex-wrap gap-2">
                        @if ($isPremium)
                            <x-ui.badge icon="bolt" size="xs" variant="dark">Premium vacature</x-ui.badge>
                        @elseif ($isFeatured)
                            <x-ui.badge size="xs" variant="featured">Uitgelicht</x-ui.badge>
                        @endif
                        @if ($isNew)
                            <x-ui.badge size="xs" variant="success">Nieuw</x-ui.badge>
                        @endif
                    </div>
                @endif

                <h3 class="line-clamp-2 text-base font-bold leading-snug text-slate-900 sm:text-lg hover:text-blue-700">

                    {{ $vacancy->title }}

                </h3>

                <p class="mt-1 text-sm font-medium text-slate-600">{{ $vacancy->company->name }}</p>

                @if ($vacancy->location || $salary)
                    <div class="mt-2 flex flex-wrap gap-x-3 gap-y-1 text-sm text-slate-600">
                        @if ($vacancy->location)
                            <span>{{ $vacancy->location }}</span>
                        @endif
                        @if ($salary)
                            <span class="font-medium text-slate-700 hover:text-blue-700">{{ $salary }}</span>
                        @endif
                    </div>
                @endif

                @if ($metadataCategories->isNotEmpty())
                    <div class="mt-3 flex flex-wrap gap-1.5">
                        @foreach ($metadataCategories as $category)
                            <x-ui.badge :variant="$badgeVariant($category)" size="xs">{{ $category->name }}</x-ui.badge>
                        @endforeach
                    </div>
                @endif

                @if ($vacancy->published_at)
                    <time class="mt-3 text-xs text-slate-500" datetime="{{ $vacancy->published_at->toDateString() }}">
                        {{ $vacancy->published_at->translatedFormat('j M Y') }}
                    </time>
                @endif
            </a>
        </div>

        <div class="flex shrink-0 flex-col items-center justify-between gap-3" data-related-vacancy-bookmark>
            <x-vacancy.save-button :vacancy="$vacancy" icon-only/>
            <x-vacancy.share-button :vacancy="$vacancy"/>
        </div>
    </div>
</article>
