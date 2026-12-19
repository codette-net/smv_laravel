@props(['errors' => []])

@if ($errors)
    <div class="mb-6 rounded-lg border border-red-200 bg-red-50 p-4 text-sm text-red-800" role="alert" data-vacancy-filter-errors>
        <p class="font-semibold">Het salaris- of tarieffilter is niet toegepast. Controleer de invoer.</p>
        <ul class="mt-2 list-inside list-disc">
            @foreach ($errors as $field => $message)
                <li id="filter-error-{{ $field }}" data-filter-error-for="{{ $field }}">{{ $message }}</li>
            @endforeach
        </ul>
        <p class="mt-2">Gebruik hele bedragen, bijvoorbeeld 3100 of € 3.100. Andere filters blijven actief.</p>
    </div>
@endif
