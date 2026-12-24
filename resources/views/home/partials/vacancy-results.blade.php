<section class="min-w-0 lg:grow" aria-labelledby="recente-vacatures" data-vacancy-results data-result-count="{{ $vacancies->total() }}" data-secondary-filter-count="{{ $secondaryFilterCount }}">
    <x-vacancy.filter-feedback :errors="$filterErrors" />
    <div class="flex flex-col gap-5 border-b border-slate-200 pb-6 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <p class="text-sm font-semibold uppercase tracking-widest text-blue-700">Actueel aanbod</p>
            <h2 class="mt-2 text-3xl font-bold tracking-tight text-slate-900" id="recente-vacatures" tabindex="-1">{{ $hasFilters ? 'Gevonden vacatures' : 'Aanbevolen vacatures' }}</h2>
        </div>
        <div class="flex w-full flex-col gap-3 sm:w-auto sm:items-end">
            <x-vacancy.sort-control :sort="$sort" :sort-options="$sortOptions" />
            <a class="text-sm font-semibold text-blue-700 transition hover:text-blue-800 focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-blue-600"
               href="{{ route('vacancies.index') }}">Bekijk alle vacatures <span aria-hidden="true">→</span></a>
        </div>
    </div>

    @if ($activeFilters)
        <div class="mt-6">
            <x-vacancy.active-filters :filters="$activeFilters" :reset-url="route('home')" live />
        </div>
    @endif

    @if ($vacancies->isNotEmpty())
        <x-vacancy.result-list :vacancies="$vacancies" class="mt-8" />
        @if ($vacancies->hasPages())
            <div class="mt-10">{{ $vacancies->links('pagination::tailwind') }}</div>
        @endif
    @else
        <div class="mt-8 rounded-xl border border-dashed border-slate-300 bg-white p-8 text-center text-slate-600">
            Er zijn op dit moment geen actuele vacatures.
        </div>
    @endif
</section>
