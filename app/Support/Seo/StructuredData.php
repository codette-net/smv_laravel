<?php

namespace App\Support\Seo;

use App\Enums\ApplicationMode;
use App\Enums\CategoryType;
use App\Enums\CompensationPeriod;
use App\Enums\SalaryBasis;
use App\Enums\VacancySource;
use App\Models\BlogPost;
use App\Models\Company;
use App\Models\Vacancy;
use App\Support\Companies\CompanyDescription;
use App\Support\Vacancies\VacancyDescription;
use Illuminate\Support\Str;

class StructuredData
{
    /** @return array<string, mixed> */
    public static function blogPosting(BlogPost $blogPost): array
    {
        $data = [
            '@context' => 'https://schema.org',
            '@type' => 'BlogPosting',
            'headline' => $blogPost->title,
            'description' => self::plainText($blogPost->excerpt ?: $blogPost->content),
            'mainEntityOfPage' => route('blog.show', $blogPost),
            'datePublished' => $blogPost->published_at?->toAtomString(),
            'dateModified' => $blogPost->updated_at->toAtomString(),
        ];

        if ($image = $blogPost->publicFeaturedImageUrl()) {
            $data['image'] = Str::startsWith($image, ['http://', 'https://']) ? $image : url($image);
        }

        $categories = $blogPost->categories
            ->where('type', CategoryType::blog_category)
            ->pluck('name')
            ->values()
            ->all();

        if ($categories !== []) {
            $data['articleSection'] = $categories;
        }

        $tags = $blogPost->tags
            ->where('type', 'blog')
            ->pluck('name')
            ->values()
            ->all();

        if ($tags !== []) {
            $data['keywords'] = $tags;
        }

        return array_filter($data);
    }

    /** @return array<string, mixed>|null */
    public static function jobPosting(Vacancy $vacancy, ?string $descriptionHtml = null): ?array
    {
        $descriptionHtml ??= app(VacancyDescription::class)->sanitize($vacancy->description);
        $description = self::jobPostingText($descriptionHtml);
        $location = JobPostingLocation::resolve($vacancy, $description);

        if ($location['issues'] !== [] || self::requiredJobPostingIssues($vacancy, $description) !== []) {
            return null;
        }

        $organization = self::organization($vacancy->company);
        // The company profile logo has no Google Jobs aspect-ratio guarantee.
        unset($organization['logo']);

        $data = [
            '@context' => 'https://schema.org',
            '@type' => 'JobPosting',
            'title' => $vacancy->title,
            'description' => $descriptionHtml,
            'hiringOrganization' => $organization,
            'url' => route('vacancies.show', $vacancy),
            'datePosted' => $vacancy->published_at->toDateString(),
            ...$location['properties'],
        ];

        $validThrough = collect([$vacancy->deadline_at, $vacancy->expires_at])
            ->filter()
            ->sort()
            ->first();

        if ($validThrough !== null) {
            $data['validThrough'] = $validThrough->toAtomString();
        }

        $employmentTypes = EmploymentType::forVacancy($vacancy);
        if ($employmentTypes !== []) {
            $data['employmentType'] = count($employmentTypes) === 1 ? $employmentTypes[0] : $employmentTypes;
        }

        if ($salary = self::salary($vacancy, $employmentTypes)) {
            $data['baseSalary'] = $salary;
        }

        return $data;
    }

    /** @return array<string, string> */
    public static function jobPostingIssues(Vacancy $vacancy, string $descriptionHtml): array
    {
        $description = self::jobPostingText($descriptionHtml);

        return [
            ...self::requiredJobPostingIssues($vacancy, $description),
            ...JobPostingLocation::resolve($vacancy, $description)['issues'],
        ];
    }

    private static function jobPostingText(string $html): string
    {
        $withBoundaries = preg_replace('/<(?:br\s*\/?|\/(?:p|h2|h3|li))>/i', ' ', $html) ?? $html;

        return Str::squish(html_entity_decode(strip_tags($withBoundaries), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    /** @return array<string, string> */
    private static function requiredJobPostingIssues(Vacancy $vacancy, string $description): array
    {
        $hasApplication = match ($vacancy->application_mode) {
            ApplicationMode::Internal => true,
            ApplicationMode::Email => filter_var($vacancy->application_email, FILTER_VALIDATE_EMAIL) !== false,
            ApplicationMode::External => $vacancy->hasExternalApplicationDestination(),
            default => false,
        };

        return array_filter([
            'title' => blank($vacancy->title) ? 'titel ontbreekt' : null,
            'description' => $description === '' || Str::lower($description) === Str::lower(Str::squish($vacancy->title))
                ? 'functieomschrijving ontbreekt of herhaalt de titel' : null,
            'employer' => blank($vacancy->company?->name) ? 'werkgever ontbreekt' : null,
            'date_posted' => $vacancy->published_at === null ? 'publicatiedatum ontbreekt' : null,
            'application' => ! $hasApplication ? 'geldige sollicitatiebestemming ontbreekt' : null,
        ]);
    }

    /** @return array<string, mixed> */
    public static function organization(Company $company, bool $withContext = false): array
    {
        $data = [
            '@type' => 'Organization',
            'name' => $company->name,
            'url' => route('bedrijven.show', $company),
        ];

        if ($logo = $company->publicLogoUrl()) {
            $data['logo'] = Str::startsWith($logo, ['http://', 'https://']) ? $logo : url($logo);
        }

        if ($withContext) {
            $data = ['@context' => 'https://schema.org', ...$data];
        }

        $description = app(CompanyDescription::class)->plainText($company->description ?? $company->tagline ?? '');
        if ($description !== '') {
            $data['description'] = $description;
        }

        $sameAs = collect([$company->website, $company->linkedin_url, $company->facebook_url, $company->instagram_url])
            ->filter(fn (?string $url): bool => filter_var($url, FILTER_VALIDATE_URL) !== false)
            ->values()
            ->all();

        if ($sameAs !== []) {
            $data['sameAs'] = $sameAs;
        }

        return $data;
    }

    public static function plainText(?string $html): string
    {
        $withoutExecutableContent = preg_replace('/<(script|style)\b[^>]*>.*?<\/\1>/is', ' ', $html ?? '') ?? '';

        return Str::squish(strip_tags($withoutExecutableContent));
    }

    /** @return array<string, mixed>|null */
    private static function salary(Vacancy $vacancy, array $employmentTypes): ?array
    {
        // A single stored bound means “from” or “up to” in the public UI.
        if ($vacancy->salary_min === null || $vacancy->salary_max === null
            || ! preg_match('/^[A-Z]{3}$/', strtoupper((string) $vacancy->salary_currency))
            || ! $vacancy->salary_period instanceof CompensationPeriod
            || $vacancy->salary_min <= 0
            || $vacancy->salary_min > $vacancy->salary_max
            // Normalized feed amounts alone do not distinguish base salary from OTE.
            || ($vacancy->source !== VacancySource::Manual
                && ! in_array($vacancy->salary_basis, [SalaryBasis::GrossOfferedHours, SalaryBasis::GrossFullTimeEquivalent], true))
            || ($vacancy->salary_basis === SalaryBasis::GrossFullTimeEquivalent && $employmentTypes !== ['FULL_TIME'])
            || $employmentTypes === ['CONTRACTOR']) {
            return null;
        }

        $value = ['@type' => 'QuantitativeValue'];

        if ($vacancy->salary_min !== $vacancy->salary_max) {
            $value['minValue'] = $vacancy->salary_min;
            $value['maxValue'] = $vacancy->salary_max;
        } else {
            $value['value'] = $vacancy->salary_min;
        }

        $value['unitText'] = strtoupper($vacancy->salary_period->value);

        return [
            '@type' => 'MonetaryAmount',
            'currency' => strtoupper($vacancy->salary_currency),
            'value' => $value,
        ];
    }
}
