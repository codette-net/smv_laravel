<x-filament-panels::page>
    <div class="space-y-6">
        <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm dark:border-white/10 dark:bg-gray-900">
            <p class="text-sm text-gray-600 dark:text-gray-300">
                Ruwe interacties van {{ $periodFrom }} tot en met {{ $periodTo }} (UTC).
                Een e-mailklik telt bij het openen van de e-mailstap. Interne sollicitaties zijn ingediende formulieren die nog in SMV staan.
                Externe en e-mailklikken kunnen herhalingen of bots bevatten en geven geen aantallen unieke bezoekers of kandidaten.
                Alleen de partner kan bevestigen hoeveel externe sollicitaties zijn voltooid.
                Ruwe weergaven en klikken worden maximaal 24 maanden bewaard.
            </p>
        </div>

        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ([
                'Detailweergaven (ruw)' => number_format($totalViews, 0, ',', '.'),
                'Externe sollicitatieklikken' => number_format($totalClicks, 0, ',', '.'),
                'E-mailklikken' => number_format($totalEmailClicks, 0, ',', '.'),
                'Interne sollicitaties' => number_format($totalApplications, 0, ',', '.'),
                'Externe sollicitatie-CTR (ruw)' => $totalCtr,
                'E-mail-CTR (ruw)' => $totalEmailCtr,
                'Sollicitatie-intentie (externe + e-mailklikken)' => number_format($totalClicks + $totalEmailClicks, 0, ',', '.'),
            ] as $label => $value)
                <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm dark:border-white/10 dark:bg-gray-900">
                    <div class="text-sm font-medium text-gray-500 dark:text-gray-400">{{ $label }}</div>
                    <div class="mt-2 text-3xl font-semibold text-gray-950 dark:text-white">{{ $value }}</div>
                </div>
            @endforeach
        </div>

        <div class="grid gap-4 lg:grid-cols-2">
            <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm dark:border-white/10 dark:bg-gray-900">
                <h2 class="text-sm font-semibold text-gray-950 dark:text-white">Per bedrijf</h2>
                <div class="mt-3 max-h-64 space-y-2 overflow-y-auto text-sm">
                    @forelse ($companyTotals as $company)
                        <div class="grid grid-cols-[minmax(0,1fr)_auto_auto_auto] gap-3">
                            <span class="truncate text-gray-600 dark:text-gray-300">{{ $company->name }}</span>
                            <span class="text-gray-500">{{ $company->view_count }} weergaven</span>
                            <span class="text-gray-500">{{ $company->click_count }} extern</span>
                            <span class="font-semibold text-gray-950 dark:text-white">{{ $this->formatCtr((int) $company->click_count, (int) $company->view_count) }}</span>
                        </div>
                    @empty
                        <p class="text-gray-500 dark:text-gray-400">Geen resultaten.</p>
                    @endforelse
                </div>
            </div>

            <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm dark:border-white/10 dark:bg-gray-900">
                <h2 class="text-sm font-semibold text-gray-950 dark:text-white">Per importbron / partner</h2>
                <div class="mt-3 max-h-64 space-y-3 overflow-y-auto text-sm">
                    @forelse ($sourceTotals as $source)
                        <div>
                            <p class="font-semibold text-gray-950 dark:text-white">{{ $source->name ?? 'Geen importbron' }}</p>
                            <p class="text-gray-600 dark:text-gray-300">
                                {{ $source->view_count }} weergaven · {{ $source->click_count }} extern · {{ $source->email_click_count }} e-mail
                            </p>
                            <p class="text-gray-600 dark:text-gray-300">
                                Externe CTR {{ $this->formatCtr((int) $source->click_count, (int) $source->view_count) }}
                                · UTM-campagne {{ $source->campaign ?? 'uitgeschakeld' }}
                            </p>
                        </div>
                    @empty
                        <p class="text-gray-500 dark:text-gray-400">Geen resultaten.</p>
                    @endforelse
                </div>
            </div>
        </div>

        {{ $this->table }}
    </div>
</x-filament-panels::page>
