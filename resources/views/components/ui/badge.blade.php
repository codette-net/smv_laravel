@props([
    'icon' => null,
    'size' => 'sm',
    'variant' => 'neutral',
])

@php
    $variantClass = match ($variant) {
        'primary' => 'border border-blue-700/20 bg-blue-500/10 text-blue-800',
        'success' => 'border border-green-700/20 bg-green-500/10 text-green-800',
        'warning' => 'border border-amber-700/20 bg-amber-500/10 text-amber-800',
        'danger' => 'border border-red-700/20 bg-red-500/10 text-red-800',
        'info' => 'border border-sky-700/20 bg-sky-500/10 text-sky-800',
        'dark' => 'border border-slate-700/25 bg-slate-700 text-white',
        'featured' => 'border border-accent-700/20 bg-accent-500/10 text-accent-800',
        'employment' => 'border border-blue-700/20 bg-blue-500/10 text-blue-800',
        'workplace' => 'border border-emerald-700/20 bg-emerald-500/10 text-emerald-800',
        'sector' => 'border border-violet-700/20 bg-violet-500/10 text-violet-800',
        'function' => 'border border-indigo-700/20 bg-indigo-500/10 text-indigo-800',
        'experience' => 'border border-amber-700/20 bg-amber-500/10 text-amber-800',
        'tag' => 'border border-dashed border-slate-500/30 bg-white text-slate-700',
        default => 'border border-gray-600/20 bg-gray-400/10 text-gray-700',
    };
@endphp

<span {{ $attributes->class([
    'inline-flex items-center rounded-full text-center font-medium leading-none',
    $variantClass,
    'text-xs px-2 py-0.5' => $size === 'xs',
    'text-sm px-2.5 py-1' => $size !== 'xs',
]) }}>
    @if ($icon === 'bolt')
        <svg class="w-3 h-3 shrink-0 fill-current text-yellow-500 mr-1" viewBox="0 0 12 12" aria-hidden="true">
            <path d="M11.953 4.29a.5.5 0 0 0-.454-.292H6.14L6.984.62A.5.5 0 0 0 6.12.173l-6 7a.5.5 0 0 0 .379.825h5.359l-.844 3.38a.5.5 0 0 0 .864.445l6-7a.5.5 0 0 0 .075-.534Z" />
        </svg>
    @endif
    {{ $slot }}
</span>
