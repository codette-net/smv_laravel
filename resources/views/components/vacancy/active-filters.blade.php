@props(['filters', 'resetUrl' => null, 'live' => false])

@if (count($filters))
    <div class="flex flex-wrap items-center gap-2" aria-label="Actieve filters" @if ($live) data-live-vacancy-filters @endif>
        <span class="text-sm font-medium text-gray-600">Actief:</span>
        @foreach ($filters as $filter)
            <a class="inline-flex items-center rounded-md border border-gray-300 bg-blue-50 px-2.5 py-1 text-xs font-medium text-gray-600 transition hover:text-blue-700 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600"
               href="{{ $filter['url'] }}">
                {{ $filter['label'] }} <span class="ml-1" aria-hidden="true">
                    <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class=" icon icon-tabler icons-tabler-outline icon-tabler-x"><path stroke="none" d="M0 0h24v24H0z" fill="none" /><path d="M18 6l-12 12" /><path d="M6 6l12 12" /></svg>
                </span><span
                    class="sr-only"> verwijderen</span>
            </a>
        @endforeach
        <a class="text-sm font-semibold text-orange-600 hover:text-orange-700 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600"
           href="{{ $resetUrl ?? route('vacancies.index') }}">Wis filters</a>
    </div>
@endif
