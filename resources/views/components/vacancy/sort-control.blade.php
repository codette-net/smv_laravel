@props([
    'sort',
    'sortOptions',
    'formId' => 'vacancy-filter-form',
])

<div class="w-full sm:w-auto" data-vacancy-sort-control>
    <label class="mb-1 block text-sm font-medium text-gray-700 sm:text-right" for="{{ $formId }}-sort">
        Sorteren
    </label>
    <select
        class="form-select w-full min-w-44 rounded-lg border-gray-300 bg-white text-gray-800 shadow-sm transition focus:border-blue-500 focus:ring-blue-500 sm:w-auto"
        data-vacancy-sort
        form="{{ $formId }}"
        id="{{ $formId }}-sort"
        name="sort"
    >
        @foreach ($sortOptions as $value => $label)
            <option value="{{ $value }}" @selected($sort === $value)>{{ $label }}</option>
        @endforeach
    </select>
</div>
