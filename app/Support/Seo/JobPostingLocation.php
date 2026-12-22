<?php

namespace App\Support\Seo;

use App\Enums\CategoryType;
use App\Enums\VacancySource;
use App\Models\Vacancy;
use Illuminate\Support\Str;

class JobPostingLocation
{
    /** @return array{properties: array<string, mixed>, issues: array<string, string>} */
    public static function resolve(Vacancy $vacancy, string $description): array
    {
        $workplaces = $vacancy->categories->where('type', CategoryType::workplace)->pluck('slug');
        $workCountry = trim((string) $vacancy->workplace_country);
        $advertisedCountry = trim((string) $vacancy->advertised_country);
        $international = preg_match('/\b(?:benelux|wereldwijd|worldwide|work from anywhere|across europe)\b|\b(?:werken|werkplek|standplaats)\s+(?:ook\s+)?(?:vanuit|in)\s+(?:het buitenland|belgi[eë]|duitsland|frankrijk|europa)\b/iu', $description) === 1;
        $actualCity = self::locality($vacancy->workplace_city);

        $explicitlyRemote = preg_match('/\b(?:100% remote|volledig remote|fully remote)\b/iu', $description) === 1;
        if (($workplaces->contains('remote') || $explicitlyRemote) && ! $workplaces->contains('hybride')) {
            $confirmedRemote = preg_match('/(?:^|[.!?]\s+)Deze functie is (?:100% remote|volledig remote)\.(?:\s|$)/iu', $description) === 1;
            $confirmedEligibility = preg_match('/(?:^|[.!?]\s+)Je werkt uitsluitend vanuit Nederland\.(?:\s|$)/iu', $description) === 1;
            $hasPhysicalWorkplace = $actualCity !== null || $workplaces->contains('op-locatie')
                || preg_match('/\b(?:hybride|hybrid|op kantoor vereist|mandatory office)\b/iu', $description) === 1;
            $hasContradictoryCountry = $international
                || preg_match('/\b(?:belgi[eë]|duitsland|frankrijk|buiten nederland|europese unie|european union|emea)\b/iu', $description) === 1
                || array_diff(array_filter([$workCountry, $advertisedCountry]), ['NL']) !== [];

            $issues = [];
            if (! $confirmedRemote || $hasPhysicalWorkplace) {
                $issues['remote'] = 'volledig remote werken is onbevestigd of tegenstrijdig';
            }
            if (! $confirmedEligibility || $hasContradictoryCountry) {
                $issues['work_country'] = 'Nederlandse werktoelating ontbreekt of is tegenstrijdig';
            }
            if ($issues !== []) {
                return ['properties' => [], 'issues' => $issues];
            }

            return [
                'properties' => [
                    'jobLocationType' => 'TELECOMMUTE',
                    'applicantLocationRequirements' => ['@type' => 'Country', 'name' => 'Netherlands'],
                ],
                'issues' => [],
            ];
        }

        $advertisedCity = self::locality($vacancy->location);
        $canUseLocation = $vacancy->source === VacancySource::Manual
            || in_array($vacancy->importSource?->slug, config('seo.feed_location_is_workplace', []), true);
        $city = $actualCity ?? ($canUseLocation && blank($vacancy->workplace_city) ? $advertisedCity : null);
        $knownDutchCity = $city !== null && in_array(Str::lower($city), config('seo.work_country_localities.NL', []), true);
        if ($actualCity === null && $knownDutchCity && $workCountry !== '' && $workCountry !== 'NL') {
            $city = null;
        }

        $defaultCountry = config('seo.default_work_country');
        $defaultLocalities = config('seo.work_country_localities', [])[$defaultCountry] ?? [];
        // Never reinterpret an explicit work country as a default country.
        $country = $workCountry;
        if ($country === '' && $actualCity === null && $canUseLocation) {
            $country = $advertisedCountry;
            if ($country !== 'NL' && $knownDutchCity) {
                $country = '';
            }
        }
        if ($country === '' && $city !== null && ! $international
            && ($advertisedCountry === '' || $advertisedCountry === $defaultCountry)
            && in_array(Str::lower($city), $defaultLocalities, true)
            && ($advertisedCity === null || in_array(Str::lower($advertisedCity), $defaultLocalities, true))) {
            $country = $defaultCountry;
        }

        $issues = [];
        if ($city === null) {
            $issues['workplace'] = 'bevestigde werkplaats ontbreekt';
        }
        if (! preg_match('/^[A-Z]{2}$/D', $country)) {
            $issues['work_country'] = 'werkland ontbreekt of is onbevestigd';
        }
        if ($issues !== []) {
            return ['properties' => [], 'issues' => $issues];
        }

        return [
            'properties' => [
                'jobLocation' => [
                    '@type' => 'Place',
                    'address' => [
                        '@type' => 'PostalAddress',
                        'addressLocality' => $city,
                        'addressCountry' => $country,
                    ],
                ],
            ],
            'issues' => [],
        ];
    }

    private static function locality(?string $value): ?string
    {
        $place = Str::squish((string) $value);
        $name = Str::lower($place);

        if ($name === '' || preg_match('/^(?:regio\b|omg(?:eving)?\b)/u', $name)
            || in_array($name, [
                'overal', 'anywhere', 'diverse locaties', 'meerdere locaties', 'remote', 'hybride', 'thuis',
                'nederland', 'netherlands', 'belgië', 'belgium', 'benelux', 'europa', 'europe',
                'drenthe', 'flevoland', 'friesland', 'gelderland', 'limburg', 'noord-brabant',
                'noord-holland', 'overijssel', 'zeeland', 'zuid-holland',
            ], true)) {
            return null;
        }

        return $place;
    }
}
