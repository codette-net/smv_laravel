@props(['vacancy'])

<div x-data="vacancyShare({ url: @js(route('vacancies.show', $vacancy)), title: @js($vacancy->title) })" data-vacancy-share>
    <x-ui.tooltip text="Deel vacature" dynamic-text="status || 'Deel vacature'">
        <button class="inline-flex size-9 items-center justify-center rounded-full border border-slate-200 bg-white text-slate-600 transition hover:border-blue-300 hover:text-blue-700 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600"
                type="button" x-cloak aria-label="Deel vacature" x-bind:aria-label="status || 'Deel vacature'" x-on:click="share()" data-share-vacancy>
            <x-ui.icon name="share-2" />
        </button>
    </x-ui.tooltip>
    <span class="sr-only" role="status" x-text="status"></span>
    <div class="absolute inset-x-3 bottom-14 z-40 rounded-lg border border-blue-200 bg-white p-3 shadow-sm" x-show="manual" x-cloak>
        <label class="block text-xs font-semibold text-slate-700">Vacaturelink
            <input class="form-input mt-1 w-full text-sm" type="text" readonly x-bind:value="url" x-ref="manualLink">
        </label>
    </div>
</div>
