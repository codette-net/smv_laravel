<div class="space-y-4">
    <p><strong>{{ $preflight['eligible'] }} geschikt</strong> · <strong>{{ $preflight['ineligible'] }} geblokkeerd</strong></p>
    <p class="text-sm text-gray-600 dark:text-gray-300">Maximaal 100 vacatures per actie. Elke vacature wordt bij uitvoering opnieuw gecontroleerd. Importbeoordeling verandert geen bronbeleid; handmatige plaatsingen vereisen een geldig credit. Ingeplande vacatures worden afzonderlijk beheerd.</p>
    @if ($preflight['eligible'] === 0)
        <p>Er zijn geen geschikte vacatures om te publiceren.</p>
    @endif
    <ul class="max-h-80 space-y-3 overflow-y-auto text-sm">
        @foreach ($preflight['rows'] as $row)
            <li class="break-words">
                <strong>{{ $row['title'] }}</strong><br>
                {{ $row['reason'] ?? 'Geschikt voor publicatie' }}
            </li>
        @endforeach
    </ul>
</div>
