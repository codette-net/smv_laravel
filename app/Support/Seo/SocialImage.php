<?php

namespace App\Support\Seo;

use Illuminate\Support\Facades\Storage;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

class SocialImage
{
    /** @return array{url: string, alt: string} */
    public static function forPage(?string $url, string $alt): array
    {
        $resolved = self::publicUrl($url);

        return $resolved === null
            ? ['url' => self::origin().'/images/smv-social.jpg', 'alt' => 'Sales en Marketing Vacatures']
            : ['url' => $resolved, 'alt' => $alt];
    }

    public static function cover(?string $url, ?Media $media): ?string
    {
        if ($media !== null && $url === $media->getUrl()) {
            if ($media->disk !== 'public') {
                return null;
            }

            $size = @getimagesize(Storage::disk('public')->path($media->getPathRelativeToRoot()));
            if ($size === false || $size[0] < 300 || $size[1] < 150 || $size[0] / $size[1] < 1.3) {
                return null;
            }
        }

        return self::mediaUrl($url, $media);
    }

    public static function mediaUrl(?string $url, ?Media $media): ?string
    {
        if ($media !== null && $url === $media->getUrl()) {
            if ($media->disk !== 'public' || ! Storage::disk('public')->exists($media->getPathRelativeToRoot())) {
                return null;
            }

            $url = parse_url($url, PHP_URL_PATH);
        }

        return self::publicUrl($url);
    }

    private static function publicUrl(?string $url): ?string
    {
        if (blank($url)) {
            return null;
        }
        if (str_starts_with($url, '/') && ! str_starts_with($url, '//') && ! str_contains($url, '\\')) {
            return self::origin().$url;
        }
        if (! filter_var($url, FILTER_VALIDATE_URL)) {
            return null;
        }

        $parts = parse_url($url);
        $host = strtolower($parts['host'] ?? '');
        $scheme = strtolower($parts['scheme'] ?? '');
        if ($host === '' || ($scheme !== 'https' && ! ($scheme === 'http' && $host === request()->getHost()))
            || isset($parts['user']) || isset($parts['pass']) || str_starts_with($host, 'prelive.')) {
            return null;
        }

        return preg_replace('/^http:/i', 'https:', $url);
    }

    private static function origin(): string
    {
        return 'https://'.request()->getHttpHost();
    }
}
