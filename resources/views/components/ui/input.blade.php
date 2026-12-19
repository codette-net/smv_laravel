@props([
    'autocomplete' => null,
    'disabled' => false,
    'error' => null,
    'id' => null,
    'label',
    'name',
    'placeholder' => null,
    'required' => false,
    'reveal' => null,
    'type' => 'text',
    'value' => null,
])

@php($id ??= $name)
@php($errorMessage = $error ?: $errors->first($name))

@php($canReveal = $reveal ?? $type === 'password')

<div @if ($canReveal) x-data="{ visible: false }" @endif>
    <label class="block text-sm font-medium mb-1" for="{{ $id }}">
        {{ $label }}
        @if ($required)
            <span class="text-red-500" aria-hidden="true">*</span>
        @endif
    </label>
    <div @if ($canReveal) class="relative" @endif>
        <input
            {{ $attributes->class([
            'form-input w-full rounded-lg border-gray-300 bg-white text-gray-800 shadow-sm transition focus:border-blue-500 focus:ring-blue-500',
            'pr-12' => $canReveal,
            'border-red-300' => $errorMessage,
            'dark:disabled:placeholder:text-gray-600 disabled:border-gray-200 dark:disabled:border-gray-700 disabled:bg-gray-100 dark:disabled:bg-gray-800 disabled:text-gray-400 dark:disabled:text-gray-600 disabled:cursor-not-allowed shadow-none' => $disabled,
            ]) }}
            id="{{ $id }}"
            name="{{ $name }}"
            type="{{ $type }}"
            @if ($canReveal) x-bind:type="visible ? 'text' : 'password'" @endif
            value="{{ old($name, $value) }}"
            @if ($placeholder) placeholder="{{ $placeholder }}" @endif
            @if ($autocomplete) autocomplete="{{ $autocomplete }}" @endif
            @if ($required) required aria-required="true" @endif
            @if ($disabled) disabled @endif
            @if ($errorMessage) aria-invalid="true" aria-describedby="{{ $id }}-error" @endif
        >
        @if ($canReveal)
            <button
                type="button"
                class="absolute inset-y-0 right-0 inline-flex w-11 items-center justify-center rounded-r-lg text-slate-500 transition hover:text-blue-700 focus-visible:z-10 focus-visible:outline-2 focus-visible:outline-offset-[-2px] focus-visible:outline-blue-600"
                x-on:click="visible = !visible"
                x-bind:aria-label="visible ? 'Verberg wachtwoord' : 'Toon wachtwoord'"
                x-bind:aria-pressed="visible.toString()"
            >
                <svg x-show="!visible" class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                    <path d="M2.5 12s3.5-6 9.5-6 9.5 6 9.5 6-3.5 6-9.5 6-9.5-6-9.5-6Z" />
                    <circle cx="12" cy="12" r="2.5" />
                </svg>
                <svg x-show="visible" x-cloak class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                    <path d="m3 3 18 18M10.6 6.2A10.7 10.7 0 0 1 12 6c6 0 9.5 6 9.5 6a17.4 17.4 0 0 1-3.1 3.8M6.4 6.7C3.9 8.3 2.5 12 2.5 12s3.5 6 9.5 6c1.2 0 2.3-.2 3.3-.6" />
                    <path d="M9.9 9.9a3 3 0 0 0 4.2 4.2" />
                </svg>
            </button>
        @endif
    </div>
    @if ($errorMessage)
        <p class="text-xs mt-1 text-red-500" id="{{ $id }}-error">{{ $errorMessage }}</p>
    @endif
</div>
