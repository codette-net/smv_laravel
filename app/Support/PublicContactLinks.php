<?php

namespace App\Support;

final class PublicContactLinks
{
    /** @return array{whatsapp: ?string, calendly: ?string, linkedin: ?string} */
    public function all(): array
    {
        return [
            'whatsapp' => $this->validated('whatsapp', ['wa.me', 'api.whatsapp.com', 'web.whatsapp.com']),
            'calendly' => $this->validated('calendly', ['calendly.com']),
            'linkedin' => $this->validated('linkedin', ['linkedin.com', 'lnkd.in']),
        ];
    }

    /** @param array<int, string> $allowedHosts */
    private function validated(string $name, array $allowedHosts): ?string
    {
        $value = config("smv.contact_links.{$name}");

        if (! is_string($value) || $value === '' || filter_var($value, FILTER_VALIDATE_URL) === false) {
            return null;
        }

        $scheme = strtolower((string) parse_url($value, PHP_URL_SCHEME));
        $host = strtolower((string) parse_url($value, PHP_URL_HOST));

        if ($scheme !== 'https' || ! collect($allowedHosts)->contains(
            fn (string $allowedHost): bool => $host === $allowedHost || str_ends_with($host, '.'.$allowedHost),
        ) || ! $this->hasValidDestination($name, $value, $host)) {
            return null;
        }

        return $value;
    }

    private function hasValidDestination(string $name, string $url, string $host): bool
    {
        $path = trim((string) parse_url($url, PHP_URL_PATH), '/');

        return match ($name) {
            'whatsapp' => $host === 'wa.me'
                ? preg_match('/^\d{7,15}$/', $path) === 1 || preg_match('#^message/[A-Za-z0-9_-]+$#', $path) === 1
                : (in_array($path, ['send', ''], true) && $this->hasWhatsAppPhoneQuery($url))
                    || preg_match('#^message/[A-Za-z0-9_-]+$#', $path) === 1,
            'calendly' => $path !== '',
            'linkedin' => $host === 'lnkd.in'
                ? $path !== ''
                : preg_match('#^(company|in)/[^/]+(?:/.*)?$#', $path) === 1,
            default => false,
        };
    }

    private function hasWhatsAppPhoneQuery(string $url): bool
    {
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        return isset($query['phone']) && is_string($query['phone'])
            && preg_match('/^\+?\d{7,15}$/', $query['phone']) === 1;
    }
}
