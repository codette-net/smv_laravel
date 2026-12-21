@extends('layouts.public')

@section('title', ($vacancy ? 'Vacature bewerken' : 'Vacaturegegevens') . ' | Sales en Marketing Vacatures')
@section('canonical', route('vacancy-placement.index'))
@section('robots', 'noindex, nofollow')

@section('content')
    @php
        $isEditing = $vacancy !== null;
        $applicationMode = old('application_mode', $vacancy?->application_mode?->value ?? \App\Enums\ApplicationMode::Internal->value);
        $fieldValue = static fn (string $field, mixed $fallback = null): mixed => old($field, $fallback);
    @endphp

    <section class="mx-auto max-w-5xl px-4 pb-16 pt-28 sm:px-6 md:pt-36">
        <x-vacancy-placement.steps :current="2" />

        <div class="mt-10 grid gap-8 lg:grid-cols-[minmax(0,1fr)_17rem]">
            <form
                class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm sm:p-9"
                action="{{ $isEditing ? route('vacancy-placement.update', $vacancy) : route('vacancy-placement.store') }}"
                method="POST"
                enctype="multipart/form-data"
            >
                @csrf
                @if ($isEditing)
                    @method('PATCH')
                @endif

                <header>
                    <p class="text-sm font-semibold uppercase tracking-widest text-blue-700">Stap 2</p>
                    <h1 class="mt-2 font-playfair-display text-3xl font-bold text-slate-900">Vacaturegegevens</h1>
                    <p class="mt-3 leading-7 text-slate-600">Vul de kern van de vacature in. Na opslaan ziet u eerst een privévoorbeeld.</p>
                </header>

                @if ($errors->any())
                    <div class="mt-6 rounded-lg border border-red-200 bg-red-50 p-4 text-sm text-red-900" role="alert" aria-labelledby="vacancy-errors-title">
                        <p class="font-semibold" id="vacancy-errors-title">Controleer de gemarkeerde velden.</p>
                        <ul class="mt-2 list-disc space-y-1 pl-5">
                            @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <div class="mt-8 space-y-8">
                    <fieldset>
                        <legend class="text-lg font-semibold text-slate-900">Basisinformatie</legend>
                        <div class="mt-5 grid gap-5 sm:grid-cols-2">
                            <div class="sm:col-span-2">
                                <x-ui.select-dropdown
                                    name="company_id"
                                    label="Bedrijf"
                                    :options="$companies->pluck('name', 'id')"
                                    :value="$fieldValue('company_id', $vacancy?->company_id ?? session('vacancy_placement.company_id'))"
                                    required
                                />
                            </div>
                            <div class="sm:col-span-2">
                                <x-ui.input name="title" label="Functietitel" :value="$vacancy?->title" required />
                            </div>
                            <div class="sm:col-span-2">
                                <x-ui.rich-textarea name="description" label="Vacaturebeschrijving" :value="$descriptionValue" rows="14" required />
                            </div>
                            <x-ui.input name="location" label="Locatie" :value="$vacancy?->location" required />
                            <div>
                                <x-ui.input name="deadline_at" label="Solliciteren kan tot en met (optioneel)" type="date" :value="$vacancy?->deadline_at?->format('Y-m-d')" />
                                <p class="mt-1 text-xs leading-5 text-slate-500">Kandidaten kunnen de hele gekozen datum solliciteren. Daarna sluit de vacature automatisch.</p>
                            </div>
                        </div>
                    </fieldset>

                    <fieldset>
                        <legend class="text-lg font-semibold text-slate-900">Dienstverband en profiel</legend>
                        <p class="mt-2 text-sm leading-6 text-slate-600">Deze kenmerken helpen kandidaten om uw vacature te vinden. Ze zijn voor dit concept optioneel.</p>
                        <div class="mt-5 grid gap-5 sm:grid-cols-2">
                            @foreach ([
                                'employment_type_category_id' => 'Dienstverband',
                                'workplace_category_id' => 'Werklocatie',
                                'sector_category_id' => 'Sector',
                                'function_area_category_id' => 'Functiegebied',
                                'experience_category_id' => 'Ervaringsniveau',
                                'qualification_category_id' => 'Opleidingsniveau',
                            ] as $field => $label)
                                <x-ui.select-dropdown
                                    :name="$field"
                                    :label="$label"
                                    :options="$taxonomyOptions[$field]"
                                    :value="$fieldValue($field, $selectedTaxonomy[$field] ?? null)"
                                    placeholder="Niet gekozen"
                                />
                            @endforeach
                        </div>
                    </fieldset>

                    @php
                        $compensationType = (string) $fieldValue('compensation_type', $compensationInput['type']);
                        $compensationMinimum = $fieldValue('compensation_min', $compensationInput['minimum']);
                        $compensationMaximum = $fieldValue('compensation_max', $compensationInput['maximum']);
                        $compensationSalaryBasis = (string) $fieldValue('compensation_salary_basis', $compensationInput['salary_basis']);
                    @endphp
                        <fieldset
                            x-data="{
                                type: @js($compensationType),
                                minimum: @js((string) ($compensationMinimum ?? '')),
                                maximum: @js((string) ($compensationMaximum ?? '')),
                                number(value) {
                                    return /^\d+(?:[.,]\d+)?$/.test(value) ? Number(String(value).replace(',', '.')) : null;
                                },
                                format(value) {
                                    const number = this.number(value);
                                    return number === null ? null : new Intl.NumberFormat('nl-NL', { maximumFractionDigits: 2 }).format(number);
                                },
                                invalidRange() {
                                    const min = this.number(this.minimum);
                                    const max = this.number(this.maximum);
                                    return min !== null && max !== null && max < min;
                                },
                                preview() {
                                    if ((this.minimum !== '' && !this.number(this.minimum)) || (this.maximum !== '' && !this.number(this.maximum))) return 'Vul een geldig bedrag in';
                                    if (this.invalidRange()) return 'Het maximum moet gelijk zijn aan of hoger zijn dan het minimum';
                                    const min = this.format(this.minimum);
                                    const max = this.format(this.maximum);
                                    if (!this.type || (!min && !max)) return 'Geen vergoeding opgegeven';
                                    const amount = min && max ? `€ ${min} – € ${max}` : (min ? `Vanaf € ${min}` : `Tot € ${max}`);
                                    return amount + ({
                                        gross_monthly_salary: ' bruto per maand',
                                        gross_hourly_wage: ' bruto per uur',
                                        freelance_hourly_rate: ' per uur (ZZP)'
                                    }[this.type] ?? '');
                                }
                            }"
                    >
                        <legend class="text-lg font-semibold text-slate-900">Vergoeding</legend>
                        <p class="mt-2 text-sm leading-6 text-slate-600">Kies eerst het type vergoeding. Bedragen zijn optioneel en worden niet naar een andere periode omgerekend.</p>
                        @if ($compensationInput['preserve_legacy'])
                            <input name="preserve_legacy_compensation" type="hidden" value="1">
                            <p class="mt-4 rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900">De bestaande vergoeding gebruikt historische of afwijkende gegevens. Deze blijven bij opslaan behouden, tenzij u hieronder bewust een nieuw type kiest.</p>
                        @endif
                        <div class="mt-5 grid gap-5 sm:grid-cols-2">
                            <div class="sm:col-span-2">
                                <x-ui.select-dropdown
                                    name="compensation_type"
                                    label="Type vergoeding"
                                    :options="collect(\App\Enums\VacancyCompensationType::cases())->mapWithKeys(fn ($type) => [$type->value => $type->getLabel()])"
                                    :value="$compensationType"
                                    placeholder="Geen vergoeding tonen"
                                    x-model="type"
                                />
                            </div>
                            <x-ui.input name="compensation_min" label="Minimum (€)" type="number" min="1" step="1" :value="$compensationMinimum" x-model="minimum" />
                            <x-ui.input name="compensation_max" label="Maximum (€)" type="number" min="1" step="1" :value="$compensationMaximum" x-model="maximum" />
                            <div class="sm:col-span-2" x-show="type === 'gross_monthly_salary'" x-cloak>
                                <x-ui.select-dropdown
                                    name="compensation_salary_basis"
                                    label="Het maandbedrag geldt voor"
                                    :options="[
                                        \App\Enums\SalaryBasis::GrossFullTimeEquivalent->value => \App\Enums\SalaryBasis::GrossFullTimeEquivalent->getLabel(),
                                        \App\Enums\SalaryBasis::GrossOfferedHours->value => \App\Enums\SalaryBasis::GrossOfferedHours->getLabel(),
                                    ]"
                                    :value="$compensationSalaryBasis"
                                    placeholder="Kies de salarisbasis"
                                />
                            </div>
                            <div class="sm:col-span-2 rounded-lg border border-blue-200 bg-blue-50 px-4 py-3" aria-live="polite" aria-atomic="true">
                                <p class="text-xs font-semibold uppercase tracking-wider text-blue-700">Voorbeeld</p>
                                <p class="mt-1 font-semibold text-slate-900" x-text="preview()"></p>
                            </div>
                        </div>
                    </fieldset>

                    <fieldset x-data="{ mode: @js($applicationMode) }">
                        <legend class="text-lg font-semibold text-slate-900">Solliciteren</legend>
                        <div class="mt-5">
                            <label class="mb-1 block text-sm font-medium" for="application_mode">Sollicitatiemethode <span class="text-red-500" aria-hidden="true">*</span></label>
                            <select class="form-select w-full rounded-lg border-gray-300 bg-white text-gray-800 shadow-sm transition focus:border-blue-500 focus:ring-blue-500" id="application_mode" name="application_mode" x-model="mode" required aria-required="true" @if ($errors->has('application_mode')) aria-invalid="true" aria-describedby="application_mode-error" @endif>
                                @foreach (\App\Enums\ApplicationMode::cases() as $mode)
                                    <option value="{{ $mode->value }}" @selected($applicationMode === $mode->value)>{{ $mode->getLabel() }}</option>
                                @endforeach
                            </select>
                            @error('application_mode')<p class="mt-1 text-xs text-red-500" id="application_mode-error">{{ $message }}</p>@enderror
                        </div>
                        <div class="mt-5" x-show="mode === 'email'">
                            <x-ui.input name="application_email" label="Sollicitatie-e-mailadres" type="email" autocomplete="email" :value="$vacancy?->application_email" />
                        </div>
                        <div class="mt-5" x-show="mode === 'external'">
                            <x-ui.input name="application_url" label="Externe sollicitatielink" type="url" placeholder="https://" :value="$vacancy?->application_url" />
                        </div>
                        <p class="mt-4 text-sm leading-6 text-slate-600" x-show="mode === 'internal'">Kandidaten gebruiken het bestaande beveiligde sollicitatieformulier van SMV.</p>
                    </fieldset>

                    <fieldset class="space-y-4">
                        <legend class="mb-2 text-lg font-semibold text-slate-900">Kaartafbeelding</legend>
                        <div>
                            <label class="mb-1 block text-sm font-medium" for="card_image_source">Afbeeldingsbron</label>
                            <select class="form-select w-full" id="card_image_source" name="card_image_source" aria-describedby="card-image-help">
                                @if ($isEditing && $vacancy->card_image_source === null)
                                    <option value="">Bestaande weergave</option>
                                @endif
                                @foreach (\App\Enums\VacancyCardImageSource::options() as $value => $label)
                                    <option value="{{ $value }}" @selected(old('card_image_source', $isEditing ? $vacancy->card_image_source?->value : 'auto') === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                            <p class="mt-2 text-xs text-slate-500" id="card-image-help">{{ \App\Enums\VacancyCardImageSource::HELP }}</p>
                            @error('card_image_source')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label class="mb-1 block text-sm font-medium" for="vacancy_cover">Eigen vacatureafbeelding</label>
                            <input class="form-input w-full" id="vacancy_cover" name="vacancy_cover" type="file" accept="image/jpeg,image/png,image/webp" aria-describedby="vacancy-cover-help">
                            <p class="mt-2 text-xs text-slate-500" id="vacancy-cover-help">JPG, PNG of WebP, maximaal 5 MB. Een nieuwe upload vervangt de huidige afbeelding.</p>
                            @if ($vacancy?->publicCoverUrl())
                                <p class="mt-2 text-xs text-slate-500">Er is al een vacatureafbeelding opgeslagen.</p>
                            @endif
                            @error('vacancy_cover')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                        </div>
                    </fieldset>
                </div>

                <div class="mt-9 flex flex-col-reverse gap-3 border-t border-slate-200 pt-6 sm:flex-row sm:items-center sm:justify-between">
                    <a class="btn justify-center border border-slate-300 bg-white text-slate-800 hover:bg-slate-50" href="{{ $isEditing ? route('vacancy-placement.preview', $vacancy) : route('vacancy-placement.index') }}">Terug</a>
                    <x-ui.button type="submit" variant="brand">Opslaan en voorbeeld bekijken →</x-ui.button>
                </div>
            </form>

            <aside class="h-fit rounded-xl border border-slate-200 bg-slate-100 p-5 lg:sticky lg:top-24">
                <p class="text-xs font-semibold uppercase tracking-widest text-blue-700">Gekozen plaatsing</p>
                <h2 class="mt-2 text-xl font-bold text-slate-900">{{ $package?->label() ?? 'Concept' }}</h2>
                @if ($package)
                    <p class="mt-1 text-slate-600">{{ $package->priceLabel() }}@if ($package->priceCents() !== null) excl. btw @endif</p>
                @endif
                <p class="mt-4 text-sm leading-6 text-slate-600">Deze keuze is een plaatsingsintentie. Er wordt in deze stap niets besteld, betaald of automatisch uitgelicht.</p>
            </aside>
        </div>
    </section>
@endsection
