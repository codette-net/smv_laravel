@props(['items' => []])

<nav class="mx-auto mb-6 max-w-6xl px-4 sm:px-6" aria-label="Broodkruimelnavigatie">
    <ol class="flex flex-wrap items-center gap-2 text-sm text-slate-500">
        @foreach ($items as $index => $item)
            @if ($index > 0)
                <li aria-hidden="true">/</li>
            @endif
            <li>
                @if (! empty($item['url']) && $index < count($items) - 1)
                    <a class="text-blue-700 hover:text-blue-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600" href="{{ $item['url'] }}">{{ $item['label'] }}</a>
                @else
                    <span aria-current="page">{{ $item['label'] }}</span>
                @endif
            </li>
        @endforeach
    </ol>
</nav>
