@props(['company', 'logoUrl', 'profile' => false])

@php($wide = filled($logoUrl) && $company->hasWideLogo())

<div data-company-logo="{{ $wide ? 'wide' : 'circle' }}" @class([
    'flex max-w-full items-center justify-center overflow-hidden bg-white shadow-sm',
    'flex-1 h-24 w-52 rounded-xl border border-slate-200 px-3 py-2 sm:w-60' => $wide,
    'size-[104px] rounded-full border-4 border-blue-400/50' => ! $wide && $profile,
    'size-20 rounded-full border border-slate-200' => ! $wide && ! $profile,
])>
    @if ($logoUrl)
        <img @class(['h-full w-full', 'object-contain' => $wide, 'object-cover' => ! $wide])
            src="{{ $logoUrl }}" alt="Logo van {{ $company->name }}">
    @else
        <span class="text-3xl font-bold text-blue-700" aria-hidden="true">
            {{ Str::upper(Str::substr($company->name, 0, 1)) }}
        </span>
    @endif
</div>
