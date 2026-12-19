@props(['dark' => false])
@php($links = app(\App\Support\PublicContactLinks::class)->all())
@if ($links['whatsapp'] || $links['calendly'])
    <div {{ $attributes->class('flex flex-wrap gap-3') }} data-direct-contact>
        @if ($links['calendly'])
            <a @class(['btn gap-2 rounded-lg border focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-500', 'border-slate-500 text-white hover:bg-slate-800' => $dark, 'border-blue-300 bg-white text-blue-700 hover:bg-blue-50' => ! $dark])
               href="{{ $links['calendly'] }}" target="_blank" rel="noopener noreferrer"><x-ui.icon name="calendar-days" />Plan een gesprek<span class="sr-only"> (nieuw venster)</span></a>
        @endif
        @if ($links['whatsapp'])
            <a @class(['btn gap-2 rounded-lg border focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-500', 'border-emerald-400 text-emerald-100 hover:bg-white/10' => $dark, 'border-emerald-700 bg-emerald-700 text-white hover:bg-emerald-800' => ! $dark])
               href="{{ $links['whatsapp'] }}" target="_blank" rel="noopener noreferrer"><x-ui.icon name="message-circle" />WhatsApp<span class="sr-only"> (nieuw venster)</span></a>
        @endif
    </div>
@endif
