@props([
    'vacancy',
    'detailUrl' => null,
    'imageFit' => null,
])

@php
    /* The dormant premium presentation remains available until the banner work is implemented. */
    $tier = $vacancy->listing_tier ?? ($vacancy->isEffectivelyFeatured() ? 'featured' : 'standard');
    $isFeatured = $tier === 'featured';
    $isPremium = $tier === 'premium';
    $coverUrl = $vacancy->company->publicCoverUrl();
    $logoUrl = $vacancy->company->publicLogoUrl();
    $imageUrl = $coverUrl ?? $logoUrl;
    $fit = in_array($imageFit, ['contain', 'cover'], true) ? $imageFit : ($coverUrl ? 'cover' : 'contain');
    $locationLabel = Str::squish((string) $vacancy->location) ?: 'Overal';
    $compensation = $vacancy->compensationSummary();
    $metadataTypes = [
        \App\Enums\CategoryType::employment_type,
        \App\Enums\CategoryType::workplace,
        \App\Enums\CategoryType::experience,
        \App\Enums\CategoryType::function_area,
        \App\Enums\CategoryType::sector,
    ];
    $metadataCategories = collect($metadataTypes)
        ->map(fn ($type) => $vacancy->categories->first(fn ($category) => $category->type === $type))
        ->filter()
        ->take($isPremium ? 4 : 3);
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
    data-demo="vacancy-card"
    data-vacancy-card
    data-card-tier="{{ $tier }}"
    @class([
        'group relative flex h-full min-w-0 rounded-2xl border bg-white shadow-sm transition duration-200 hover:-translate-y-0.5 hover:shadow-md',
        'flex-col' => ! $isPremium,
        'flex-col sm:col-span-2 md:grid md:grid-cols-[minmax(16rem,0.9fr)_minmax(0,1.35fr)]' => $isPremium,
        'border-slate-200' => $tier === 'standard',
        'border-blue-300/70 bg-gradient-to-b from-blue-50/70 via-white to-white shadow-blue-900/10' => $isFeatured,
        'border-blue-300 bg-gradient-to-br from-blue-50 via-white to-blue-100/60 shadow-blue-900/15' => $isPremium,
    ])
>
    <div class="absolute right-3 top-3 z-30" data-vacancy-bookmark>
        <x-vacancy.save-button :vacancy="$vacancy" icon-only />
    </div>

    <div @class(['relative shrink-0', 'md:h-full' => $isPremium])>
        @if ($isFeatured || $isPremium)
            <div class="smv-featured-ribbon pointer-events-none absolute -top-1 left-4 z-20 inline-flex size-10 items-center justify-center rounded-xl rounded-tl-none bg-blue-700 text-white shadow-sm" data-featured-ribbon aria-hidden="true">
                <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false" class="icon">
                    <path d="M12 17.75l-6.172 3.245l1.179 -6.873l-5 -4.867l6.9 -1l3.086 -6.253l3.086 6.253l6.9 1l-5 4.867l1.179 6.873l-6.158 -3.245" />
                </svg>
            </div>
            <span class="pointer-events-none absolute -bottom-3 left-4 z-20 rounded-full border border-blue-800 bg-blue-700 px-3 py-1.5 text-xs font-semibold leading-none text-white" data-featured-badge>
                {{ $isPremium ? 'Premium vacature' : 'Uitgelicht' }}
            </span>
        @endif

        <a
            data-vacancy-card-media
            href="{{ $detailUrl ?? '#' }}"
            @class([
                'relative flex items-center justify-center overflow-hidden border-b border-slate-100 bg-white',
                'aspect-[16/9] w-full rounded-t-2xl' => ! $isPremium,
                'min-h-52 rounded-t-2xl md:h-full md:rounded-l-2xl md:rounded-tr-none' => $isPremium,
            ])
        >
            @if ($imageUrl)
                <img
                    @class([
                        'h-full w-full',
                        'object-cover' => $fit === 'cover',
                        'object-contain p-6' => $fit === 'contain' && ! ($isFeatured || $isPremium),
                        'object-contain px-14 py-6' => $fit === 'contain' && ($isFeatured || $isPremium),
                        'md:py-8' => $isPremium && $fit === 'contain',
                    ])
                    src="{{ $imageUrl }}"
                    alt="{{ filled($coverUrl) ? 'Beeld van '.$vacancy->company->name : 'Logo van '.$vacancy->company->name }}"
                    loading="lazy"
                >
            @else
                <span class="text-5xl font-bold text-slate-300" aria-hidden="true">
                    {{ Str::upper(Str::substr($vacancy->company->name, 0, 1)) }}
                </span>
                <span class="sr-only">Geen bedrijfsafbeelding beschikbaar</span>
            @endif
        </a>
    </div>

    <div @class(['flex min-w-0 grow flex-col p-4', 'md:p-5' => $isPremium, 'pt-7 md:pt-7' => $isFeatured || $isPremium])>
        <div class="grow">
            <h2 @class(['font-bold leading-snug tracking-tight text-slate-900 text-balance', 'text-lg' => ! $isPremium, 'text-2xl' => $isPremium])>
                <a class="transition hover:text-blue-700 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600" href="{{ $detailUrl ?? '#' }}">
                    {{ $vacancy->title }}
                </a>
            </h2>

            <a class="mt-1.5 block text-sm font-medium text-slate-600 transition hover:text-blue-700" href="{{ route('bedrijven.show', $vacancy->company) }}">
                {{ $vacancy->company->name }}
            </a>

            <p class="mt-3 flex items-center gap-1.5 text-sm text-slate-600" data-vacancy-location>
                <svg class="size-4 shrink-0 text-blue-700" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 21s6-5.25 6-11a6 6 0 1 0-12 0c0 5.75 6 11 6 11Z" />
                    <circle cx="12" cy="10" r="2" />
                </svg>
                {{ $locationLabel }}
            </p>

            @if ($compensation)
                <p class="mt-3 text-sm font-semibold leading-5 text-slate-800" data-compensation-summary>
                    {{ $compensation }}
                </p>
            @endif

            @if ($metadataCategories->isNotEmpty())
                <div class="mt-3 flex flex-wrap gap-1.5" data-vacancy-metadata>
                    @foreach ($metadataCategories as $category)
                        @if ($category->publicVacancyUrl())
                            <a class="rounded-full focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600" href="{{ $category->publicVacancyUrl() }}" aria-label="Bekijk vacatures in {{ $category->name }}">
                                <x-ui.badge size="xs" :variant="$badgeVariant($category)">{{ $category->name }}</x-ui.badge>
                            </a>
                        @else
                            <x-ui.badge size="xs" :variant="$badgeVariant($category)">{{ $category->name }}</x-ui.badge>
                        @endif
                    @endforeach
                </div>
            @endif

            @if ($isPremium && $vacancy->excerpt)
                <p class="mt-4 text-sm leading-6 text-slate-600">
                    {{ Str::limit($vacancy->excerpt, 160) }}
                </p>
            @endif
        </div>

        <div class="mt-5 border-t border-slate-100 pt-4">
            <div class="space-y-1 text-xs text-slate-500">
                @if ($vacancy->published_at)
                    <p>Geplaatst <span class="font-medium text-slate-700">{{ $vacancy->published_at->diffForHumans() }}</span></p>
                @endif
                @if ($vacancy->deadline_at)
                    <p class="font-medium text-slate-700">{{ $vacancy->applicationDeadlineLabel() }}</p>
                @endif
            </div>

            @if ($detailUrl)
                <a class="mt-4 inline-flex w-full items-center justify-center rounded-lg bg-blue-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-blue-700 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600" href="{{ $detailUrl }}">
                    Bekijk vacature
                    <span class="ml-2 transition-transform duration-150 group-hover:translate-x-1" aria-hidden="true">→</span>
                </a>
            @endif
        </div>
    </div>
</article>
