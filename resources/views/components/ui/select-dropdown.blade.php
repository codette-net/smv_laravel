@props([
    'error' => null,
    'id' => null,
    'label',
    'name',
    'options' => [],
    'placeholder' => 'Selecteer een optie',
    'required' => false,
    'searchable' => false,
    'searchPlaceholder' => 'Zoek een optie',
    'value' => null,
])

@php
    $id ??= $name;
    $options = collect($options)->mapWithKeys(fn ($optionLabel, $optionValue) => [(string) $optionValue => (string) $optionLabel]);
    $currentValue = (string) old($name, $value ?? '');
    $selectedLabel = $options->get($currentValue, $placeholder);
    $errorMessage = $error ?: $errors->first($name);
    $menuId = $id.'-options';
    $xAttributes = $attributes->whereStartsWith('x-');
@endphp

<div>
    <label class="block text-sm font-medium mb-1" for="{{ $id }}-fallback" id="{{ $id }}-label">
        {{ $label }}
        @if ($required)
            <span class="text-red-500" aria-hidden="true">*</span>
        @endif
    </label>
    <div
        class="relative inline-flex w-full"
        x-data="{
            enhanced: false,
            searchable: @js($searchable),
            search: '',
            open: false,
            value: @js($currentValue),
            label: @js($selectedLabel),
            options: @js($options),
            placeholder: @js($placeholder),
            init() { this.enhanced = true; this.$watch('value', () => this.syncLabel()); },
            syncLabel() { this.label = this.options[this.value] ?? this.placeholder; },
            syncFromInput() { this.value = this.$refs.input.value; this.search = ''; this.syncLabel(); },
            matches(text) { return text.toLocaleLowerCase('nl').includes(this.search.trim().toLocaleLowerCase('nl')); },
            visibleOptions() {
                return [...this.$refs.options.querySelectorAll('[role=option]')].filter(option =>
                    ! this.searchable || (option.dataset.optionValue === ''
                        ? this.search.trim() === ''
                        : this.matches(option.dataset.optionLabel))
                );
            },
            moveOption(current, step) {
                const options = this.visibleOptions();
                const index = options.indexOf(current);
                options[Math.max(0, Math.min(options.length - 1, index + step))]?.focus();
            },
            openMenu() { this.search = ''; this.open = true; this.$nextTick(() => { if (! this.open || this.$refs.options.contains(document.activeElement)) return; if (this.searchable) { this.$refs.search.focus(); return; } const selected = this.$refs.options.querySelector('[aria-selected=true]'); (selected ?? this.$refs.options.querySelector('button'))?.focus(); }); }
        }"
        x-modelable="value"
        {{ $xAttributes }}
        x-on:select-dropdown-sync.window="syncFromInput()"
        x-on:focusout="if (! $el.contains($event.relatedTarget)) open = false"
    >
        <select
            class="form-select w-full rounded-lg border border-slate-300 bg-white text-gray-700 shadow-sm transition hover:border-slate-400 focus:border-blue-600 focus:ring-2 focus:ring-blue-100"
            id="{{ $id }}-fallback"
            name="{{ $name }}"
            x-show="! enhanced"
            :disabled="enhanced"
            @if ($required) required @endif
        >
            <option value="">{{ $placeholder }}</option>
            @foreach ($options as $optionValue => $optionLabel)
                <option value="{{ $optionValue }}" @selected($currentValue === $optionValue)>{{ $optionLabel }}</option>
            @endforeach
        </select>
        <input
            name="{{ $name }}"
            type="hidden"
            value="{{ $currentValue }}"
            x-model="value"
            x-ref="input"
            disabled
            :disabled="! enhanced"
            @if ($required) required @endif
        >
        <button
            class="btn min-w-44 w-full justify-between rounded-lg border bg-white text-gray-700 shadow-sm transition hover:text-gray-900 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600"
            id="{{ $id }}"
            type="button"
            aria-haspopup="listbox"
            aria-labelledby="{{ $id }}-label {{ $id }}"
            aria-controls="{{ $menuId }}"
            @if ($required) aria-required="true" @endif
            @if ($errorMessage) aria-invalid="true" aria-describedby="{{ $id }}-error" @endif
            :aria-expanded="open"
            :class="open ? 'border-blue-600 ring-2 ring-blue-100 text-slate-900' : 'border-slate-300 hover:border-slate-400'"
            x-ref="trigger"
            x-cloak
            x-show="enhanced"
            x-on:click.prevent="open ? open = false : openMenu()"
            x-on:keydown.arrow-down.prevent="openMenu()"
            x-on:keydown.arrow-up.prevent="openMenu()"
            x-on:keydown.enter.prevent="open ? open = false : openMenu()"
            x-on:keydown.space.prevent="open ? open = false : openMenu()"
        >
            <span class="flex min-w-0 items-center">
                <span class="truncate" x-text="label"></span>
            </span>
            <svg class="shrink-0 ml-1 fill-current text-gray-400" width="11" height="7" viewBox="0 0 11 7" aria-hidden="true">
                <path d="M5.4 6.8 0 1.4 1.4 0l4 4 4-4 1.4 1.4z" />
            </svg>
        </button>
        <div
            class="z-20 absolute top-full left-0 mt-1 max-h-64 w-full overflow-y-auto rounded-lg border border-slate-300 bg-white py-1.5 shadow-lg"
            @unless ($searchable)
                id="{{ $menuId }}" role="listbox" aria-labelledby="{{ $id }}-label"
            @endunless
            x-ref="menu"
            x-on:click.outside="if (! $refs.trigger.contains($event.target)) open = false"
            x-on:keydown.escape.window="if (open) { open = false; $refs.trigger.focus() }"
            x-show="enhanced && open"
            x-transition:enter="transition ease-out duration-100 transform"
            x-transition:enter-start="opacity-0 -translate-y-2"
            x-transition:enter-end="opacity-100 translate-y-0"
            x-transition:leave="transition ease-out duration-100"
            x-transition:leave-start="opacity-100"
            x-transition:leave-end="opacity-0"
            x-cloak
        >
            @if ($searchable)
                <div class="px-2 pb-2">
                    <label class="sr-only" for="{{ $id }}-search">{{ $searchPlaceholder }}</label>
                    <input class="form-input w-full rounded-md border-slate-300 text-sm focus:border-blue-600 focus:ring-blue-100"
                           id="{{ $id }}-search" type="search" placeholder="{{ $searchPlaceholder }}"
                           autocomplete="off" x-model="search" x-ref="search"
                           aria-controls="{{ $menuId }}"
                           x-on:input.stop x-on:change.stop
                           x-on:keydown.arrow-down.prevent="$nextTick(() => requestAnimationFrame(() => visibleOptions()[0]?.focus()))"
                           x-on:keydown.enter.prevent="$nextTick(() => requestAnimationFrame(() => visibleOptions()[0]?.click()))">
                </div>
            @endif
            <div @class(['divide-y divide-slate-200 text-sm font-medium text-gray-600', 'border-t border-slate-300' => $searchable])
                 @if ($searchable) id="{{ $menuId }}" role="listbox" aria-labelledby="{{ $id }}-label" @endif
                 x-ref="options">
                <button
                    class="flex w-full cursor-pointer items-center justify-between px-3 py-2 hover:bg-blue-50 focus:bg-blue-50 focus:outline-none"
                    type="button"
                    role="option"
                    data-option-value=""
                    x-show="! searchable || search.trim() === ''"
                    :class="value === '' && 'bg-blue-50 text-blue-800'"
                    :aria-selected="value === ''"
                    x-on:click="value = ''; $refs.input.value = ''; label = @js($placeholder); open = false; $refs.input.dispatchEvent(new Event('change', { bubbles: true })); $nextTick(() => $refs.trigger.focus())"
                    x-on:keydown.arrow-down.prevent="moveOption($el, 1)"
                    x-on:keydown.home.prevent="visibleOptions()[0]?.focus()"
                    x-on:keydown.end.prevent="visibleOptions().at(-1)?.focus()"
                >
                    <span>{{ $placeholder }}</span>
                    <svg class="shrink-0 ml-2 fill-current text-blue-500" :class="value !== '' && 'invisible'" width="12" height="9" viewBox="0 0 12 9" aria-hidden="true"><path d="m10.28.28-6.291 6.295L1.695 4.28A1 1 0 0 0 .28 5.695l3 3a1 1 0 0 0 1.414 0l7-7A1 1 0 0 0 10.28.28Z" /></svg>
                </button>
                @foreach ($options as $optionValue => $optionLabel)
                    <button
                        class="flex w-full cursor-pointer items-center justify-between px-3 py-2 hover:bg-blue-50 focus:bg-blue-50 focus:outline-none"
                        type="button"
                        role="option"
                        data-option-value="{{ $optionValue }}"
                        data-option-label="{{ $optionLabel }}"
                        x-show="! searchable || matches(@js($optionLabel))"
                        :class="value === @js($optionValue) && 'bg-blue-50 text-blue-800'"
                        :aria-selected="value === @js($optionValue)"
                        x-on:click="value = @js($optionValue); $refs.input.value = @js($optionValue); label = @js($optionLabel); open = false; $refs.input.dispatchEvent(new Event('change', { bubbles: true })); $nextTick(() => $refs.trigger.focus())"
                        x-on:keydown.arrow-down.prevent="moveOption($el, 1)"
                        x-on:keydown.arrow-up.prevent="moveOption($el, -1)"
                        x-on:keydown.home.prevent="visibleOptions()[0]?.focus()"
                        x-on:keydown.end.prevent="visibleOptions().at(-1)?.focus()"
                    >
                        <span class="text-left">{{ $optionLabel }}</span>
                        <svg class="shrink-0 ml-2 fill-current text-blue-500" :class="value !== @js($optionValue) && 'invisible'" width="12" height="9" viewBox="0 0 12 9" aria-hidden="true"><path d="m10.28.28-6.291 6.295L1.695 4.28A1 1 0 0 0 .28 5.695l3 3a1 1 0 0 0 1.414 0l7-7A1 1 0 0 0 10.28.28Z" /></svg>
                    </button>
                @endforeach
            </div>
            @if ($searchable)
                <p class="px-3 py-2 text-sm text-slate-500" role="status"
                   x-show="! Object.values(options).some(option => matches(option))">Geen plaatsen gevonden.</p>
            @endif
        </div>
    </div>
    @if ($errorMessage)
        <p class="text-xs mt-1 text-red-500" id="{{ $id }}-error">{{ $errorMessage }}</p>
    @endif
</div>
