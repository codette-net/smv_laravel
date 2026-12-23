<?php

namespace App\Support\Analytics;

use App\Models\ImportSource;
use App\Models\Vacancy;

class ExternalApplicationUrlBuilder
{
    public function build(Vacancy $vacancy): ?string
    {
        if (! $vacancy->hasExternalApplicationDestination()) {
            return null;
        }

        $url = $vacancy->application_url;
        $source = $vacancy->importSource()->withTrashed()->first();
        $campaign = $this->campaign($source);

        if ($campaign === null) {
            return $url;
        }

        $settings = $this->settings($source);
        $parameters = [
            'utm_source' => $this->label($settings['utm_source'] ?? null) ?? 'salesenmarketingvacatures',
            'utm_medium' => $this->label($settings['utm_medium'] ?? null) ?? 'jobboard',
            'utm_campaign' => $campaign,
        ];

        if (($settings['include_vacancy_id'] ?? false) === true) {
            $parameters['utm_content'] = 'smv-'.$vacancy->getKey();
        }

        // Inspect only the keys. Parsing and rebuilding the query can change partner values or drop duplicates.
        $query = parse_url($url, PHP_URL_QUERY) ?? '';
        foreach (preg_split('/[&;]/', $query) as $parameter) {
            $name = urldecode(explode('=', $parameter, 2)[0]);
            $name = explode('[', $name, 2)[0];

            if ($this->isSensitiveParameter($name)) {
                return $url;
            }

            unset($parameters[strtolower($name)]);
        }

        if ($parameters === []) {
            return $url;
        }

        [$destination, $fragment] = array_pad(explode('#', $url, 2), 2, null);
        $separator = match (true) {
            $query !== '' => '&',
            str_ends_with($destination, '?') => '',
            default => '?',
        };

        return $destination.$separator.http_build_query($parameters, encoding_type: PHP_QUERY_RFC3986)
            .($fragment === null ? '' : '#'.$fragment);
    }

    public function campaign(?ImportSource $source): ?string
    {
        $settings = $this->settings($source);

        if (($settings['enabled'] ?? true) !== true || ($settings['preserve_url'] ?? false) === true) {
            return null;
        }

        return $this->label($settings['utm_campaign'] ?? null) ?? $this->label($source?->slug) ?? 'handmatig';
    }

    private function isSensitiveParameter(string $name): bool
    {
        $name = preg_replace('/(?<=[a-z0-9])(?=[A-Z])/', '_', trim($name));

        return (bool) preg_match('/(?:^|[-_])(?:sig(?:nature)?|hmac|token|auth(?:orization)?|credential|expires?|expiry|policy|secret|password|session(?:id)?)(?:$|[-_])|^(?:x-amz-|x-goog-|key-pair-id$|apikey$|api[-_]key$|access[-_]key$|jwt$)/i', $name);
    }

    private function settings(?ImportSource $source): array
    {
        return (array) data_get($source?->configuration, 'application_attribution', []);
    }

    private function label(mixed $value): ?string
    {
        return is_string($value) && preg_match('/\A[a-z0-9][a-z0-9_-]{0,79}\z/i', $value) ? $value : null;
    }
}
