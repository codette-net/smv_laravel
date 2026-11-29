@props([
    'vacancy',
    'detailUrl',
])

@php
    $bannerImageUrl = $vacancy->promotionalBannerImageUrl() ?? $vacancy->company->publicCoverUrl() ?? $vacancy->company->publicLogoUrl();
    $imageIsCompanyLogo = $bannerImageUrl !== null
        && $bannerImageUrl === $vacancy->company->publicLogoUrl()
        && blank($vacancy->company->publicCoverUrl());
@endphp

<article
    class="group relative self-center overflow-hidden rounded-2xl border border-blue-200 bg-gradient-to-br from-blue-50 via-white to-emerald-50 shadow-sm sm:col-span-2"
    data-promotional-vacancy-banner
    style="grid-column: 1 / -1;">
    <div class="grid min-w-0 md:grid-cols-[minmax(15rem,0.8fr)_minmax(0,1.2fr)]">
        <a class="relative flex min-h-52 items-center justify-center overflow-hidden bg-slate-100 md:min-h-full"
           href="{{ $detailUrl }}">
            @if ($bannerImageUrl)
                <img class="h-full w-full {{ $imageIsCompanyLogo ? 'object-contain p-8' : 'object-cover' }}"
                     src="{{ $bannerImageUrl }}"
                     alt="{{ $imageIsCompanyLogo ? 'Logo van '.$vacancy->company->name : 'Beeld bij '.$vacancy->title }}"
                     loading="lazy">
            @else
                <span class="text-6xl font-bold text-slate-300"
                      aria-hidden="true">{{ Str::upper(Str::substr($vacancy->company->name, 0, 1)) }}</span>
                <span class="sr-only">Geen bedrijfsafbeelding beschikbaar</span>
            @endif
        </a>

        <div class="flex min-w-0 flex-col p-5 sm:p-6">
            <div class="absolute right-3 top-3 z-10" data-vacancy-bookmark>
                <x-vacancy.save-button :vacancy="$vacancy" icon-only/>
            </div>
            <div class="grow pr-10">
                <p class="text-xs font-semibold uppercase tracking-[0.18em] text-emerald-700">Uitgelichte vacature</p>
                <h2 class="mt-3 text-2xl font-bold leading-tight tracking-tight text-slate-900 text-balance">
                    <a class="transition hover:text-blue-700 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600"
                       href="{{ $detailUrl }}">{{ $vacancy->title }}</a>
                </h2>
                <a class="mt-2 block text-sm font-medium text-slate-600 transition hover:text-blue-700"
                   href="{{ route('bedrijven.show', $vacancy->company) }}">{{ $vacancy->company->name }}</a>
                @if ($vacancy->promotional_banner_text)
                    <p class="mt-4 max-w-prose text-sm leading-6 text-slate-700">{{ $vacancy->promotional_banner_text }}</p>
                @endif
                @if ($vacancy->location)

                    <p class="mt-3 flex items-center gap-1.5 text-sm text-slate-600" data-vacancy-location>
                        <svg class="size-4 shrink-0 text-blue-700" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 21s6-5.25 6-11a6 6 0 1 0-12 0c0 5.75 6 11 6 11Z" />
                            <circle cx="12" cy="10" r="2" />
                        </svg>
                        {{ $vacancy->location }}
                    </p>
                @endif
            </div>
            <a class="mt-6 inline-flex w-full items-center justify-center rounded-lg bg-blue-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-blue-700 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600"
               href="{{ $detailUrl }}">
                Bekijk vacature <span class="ml-2" aria-hidden="true">→</span>
            </a>
        </div>
    </div>
</article>
