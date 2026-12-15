@props(['vacancies'])

<div {{ $attributes->class('space-y-4') }} data-vacancy-result-list>
    @foreach ($vacancies->getCollection()->chunkWhile(fn ($vacancy, $key, $chunk) => ! $vacancy->isPromotionalBannerActive() && ! $chunk->last()->isPromotionalBannerActive()) as $group)
        @if ($group->first()->isPromotionalBannerActive())
            <x-vacancy.promotional-banner :vacancy="$group->first()" :detail-url="route('vacancies.show', $group->first())" />
        @else
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-[repeat(auto-fill,minmax(16rem,18rem))] sm:justify-start" data-vacancy-card-grid>
                @foreach ($group as $vacancy)
                    <x-vacancy.card :vacancy="$vacancy" :detail-url="route('vacancies.show', $vacancy)" />
                @endforeach
            </div>
        @endif
    @endforeach
</div>
