<?php

namespace App\Models;

use App\Actions\CommercialMail\RecordCommercialNotification;
use App\Actions\Placements\ActivatePlacementCredit;
use App\Enums\AdvertisingPackage;
use App\Enums\ApplicationMode;
use App\Enums\CompensationPeriod;
use App\Enums\SalaryBasis;
use App\Enums\VacancyCardImageSource;
use App\Enums\VacancySource;
use App\Enums\VacancyStatus;
use App\Support\Commerce\VacancyFeaturedBenefit;
use App\Support\Vacancies\VacancyCommercialPriority;
use App\Support\Vacancies\VacancyDescription;
use Database\Factories\VacancyFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\Sluggable\HasSlug;
use Spatie\Sluggable\SlugOptions;
use Spatie\Tags\HasTags;

class Vacancy extends Model implements HasMedia
{
    /** @use HasFactory<VacancyFactory> */
    use HasFactory, HasSlug, HasTags, InteractsWithMedia, SoftDeletes;

    protected static function booted(): void
    {
        static::saving(function (Vacancy $vacancy): void {
            if ($vacancy->isDirty('description')) {
                $vacancy->description = app(VacancyDescription::class)->sanitize($vacancy->description);
            }

            foreach (['salary_min', 'salary_max', 'rate_min', 'rate_max'] as $field) {
                if ($vacancy->isDirty($field) && ($vacancy->getAttributes()[$field] ?? null) === '') {
                    $vacancy->setAttribute($field, null);
                }
            }

            foreach (['salary_currency', 'rate_currency'] as $field) {
                if (! $vacancy->isDirty($field)) {
                    continue;
                }

                $currency = $vacancy->getAttribute($field);
                $vacancy->setAttribute($field, filled($currency) ? strtoupper(trim((string) $currency)) : null);
            }

            $wasPublished = $vacancy->exists
                && $vacancy->getRawOriginal('status') === VacancyStatus::Active->value;

            if ($vacancy->status === VacancyStatus::Active
                && $vacancy->published_at === null
                && ! $wasPublished) {
                $vacancy->published_at = now();
            }
        });

        static::saved(function (Vacancy $vacancy): void {
            if (! $vacancy->wasChanged('id')
                && $vacancy->wasChanged(['status', 'published_at', 'deadline_at', 'expires_at', 'is_filled'])) {
                app(RecordCommercialNotification::class)->vacancyPublished($vacancy);
            }

            if ($vacancy->status === VacancyStatus::Active) {
                app(ActivatePlacementCredit::class)->execute($vacancy);
            }
        });
    }

    public const COVER_COLLECTION = 'vacancy-cover';

    public const IMAGE_MAX_KB = 5120;

    public const IMAGE_MIME_TYPES = ['image/jpeg', 'image/png', 'image/webp'];

    protected $attributes = ['card_image_source' => 'auto'];

    protected $fillable = [
        'company_id',
        'card_image_source',
        'import_source_id',
        'title',
        'slug',
        'description',
        'location',
        'advertised_state',
        'advertised_country',
        'advertised_postal_code',
        'workplace_city',
        'workplace_country',
        'application_email',
        'application_url',
        'application_mode',
        'salary_min',
        'salary_max',
        'salary_currency',
        'salary_period',
        'salary_basis',
        'source_salary_text',
        'source_language',
        'source_product_code',
        'rate_min',
        'rate_max',
        'rate_currency',
        'rate_period',
        'reference',
        'source_reference',
        'source_requisition_id',
        'last_seen_at',
        'last_seen_import_id',
        'missing_since',
        'source_offlined_at',
        'published_at',
        'deadline_at',
        'expires_at',
        'is_featured',
        'promotional_banner_enabled',
        'promotional_banner_starts_at',
        'promotional_banner_ends_at',
        'promotional_banner_text',
        'commercial_priority_adjustment',
        'is_filled',
        'status',
        'source',
        'placement_package',
    ];

    protected function casts(): array
    {
        return [
            'published_at' => 'datetime',
            'deadline_at' => 'datetime',
            'expires_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'missing_since' => 'datetime',
            'source_offlined_at' => 'datetime',
            'is_featured' => 'boolean',
            'promotional_banner_enabled' => 'boolean',
            'promotional_banner_starts_at' => 'datetime',
            'promotional_banner_ends_at' => 'datetime',
            'commercial_priority_adjustment' => 'integer',
            'is_filled' => 'boolean',
            'salary_min' => 'integer',
            'salary_max' => 'integer',
            'rate_min' => 'integer',
            'rate_max' => 'integer',
            'salary_period' => CompensationPeriod::class,
            'salary_basis' => SalaryBasis::class,
            'rate_period' => CompensationPeriod::class,
            'status' => VacancyStatus::class,
            'source' => VacancySource::class,
            'card_image_source' => VacancyCardImageSource::class,
            'application_mode' => ApplicationMode::class,
            'placement_package' => AdvertisingPackage::class,
        ];
    }

    public function getSlugOptions(): SlugOptions
    {
        return SlugOptions::create()
            ->generateSlugsFrom('title')
            ->saveSlugsTo('slug')
            ->doNotGenerateSlugsOnUpdate();
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection(self::COVER_COLLECTION)
            ->useDisk('public')
            ->acceptsMimeTypes(self::IMAGE_MIME_TYPES)
            ->singleFile();

        $this->addMediaCollection('promotional-banner')
            ->useDisk('public')
            ->acceptsMimeTypes(self::IMAGE_MIME_TYPES)
            ->singleFile();
    }

    public function publicCoverUrl(): ?string
    {
        $media = $this->getFirstMedia(self::COVER_COLLECTION);

        if ($media?->disk !== 'public' || ! Storage::disk('public')->exists($media->getPathRelativeToRoot())) {
            return null;
        }

        return $media->getUrl();
    }

    /** @return array{url: ?string, isLogo: bool} */
    public function cardImage(): array
    {
        $source = $this->card_image_source;
        $fallback = [
            VacancyCardImageSource::VacancyCover,
            VacancyCardImageSource::CompanyLogo,
            VacancyCardImageSource::CompanyCover,
        ];

        // Vacancies saved before source selection retain their directory card priority.
        $sources = match ($source) {
            null => [VacancyCardImageSource::VacancyCover, VacancyCardImageSource::CompanyCover, VacancyCardImageSource::CompanyLogo],
            VacancyCardImageSource::Auto => $fallback,
            default => [$source, ...$fallback],
        };

        foreach (array_unique($sources, SORT_REGULAR) as $candidate) {
            $url = match ($candidate) {
                VacancyCardImageSource::VacancyCover => $this->publicCoverUrl(),
                VacancyCardImageSource::CompanyLogo => $this->company->publicLogoUrl(verifyFile: true),
                VacancyCardImageSource::CompanyCover => $this->company->publicCoverUrl(verifyFile: true),
            };

            if (filled($url)) {
                return ['url' => $url, 'isLogo' => $candidate === VacancyCardImageSource::CompanyLogo];
            }
        }

        return ['url' => null, 'isLogo' => false];
    }

    public function isPromotionalBannerActive(?Carbon $now = null): bool
    {
        $now ??= now();

        return $this->promotional_banner_enabled
            && ($this->promotional_banner_starts_at === null || $this->promotional_banner_starts_at->lessThanOrEqualTo($now))
            && ($this->promotional_banner_ends_at === null || $this->promotional_banner_ends_at->greaterThanOrEqualTo($now))
            && (array_key_exists('is_active_promotional_banner', $this->getAttributes())
                ? (bool) $this->getAttribute('is_active_promotional_banner')
                : self::query()->publiclyVisible()->whereKey($this->getKey())
                    ->whereHas('company', fn (Builder $query): Builder => $query->publiclyVisible())->exists());
    }

    public function scopeWithFeaturedBenefit(Builder $query): Builder
    {
        return app(VacancyFeaturedBenefit::class)->addSelects($query);
    }

    public function isEffectivelyFeatured(): bool
    {
        return app(VacancyFeaturedBenefit::class)->isFeatured($this);
    }

    public function promotionalBannerImageUrl(): ?string
    {
        return $this->getFirstMediaUrl('promotional-banner') ?: null;
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function applications(): HasMany
    {
        return $this->hasMany(Application::class);
    }

    public function hasExternalApplicationDestination(): bool
    {
        if (! filter_var($this->application_url, FILTER_VALIDATE_URL)) {
            return false;
        }

        $parts = parse_url($this->application_url);

        return is_array($parts)
            && isset($parts['scheme'], $parts['host'])
            && in_array(strtolower($parts['scheme']), ['http', 'https'], true)
            && ! isset($parts['user'])
            && ! isset($parts['pass']);
    }

    public function outboundApplyClicks(): HasMany
    {
        return $this->hasMany(OutboundApplyClick::class);
    }

    public function hasEmailApplicationDestination(): bool
    {
        return filter_var($this->application_email, FILTER_VALIDATE_EMAIL) !== false
            && ! preg_match('/[\x00-\x1f\x7f]/', $this->application_email);
    }

    public function detailViews(): HasMany
    {
        return $this->hasMany(VacancyDetailView::class);
    }

    public function placementCredits(): HasMany
    {
        return $this->hasMany(PlacementCredit::class);
    }

    public function importSource(): BelongsTo
    {
        return $this->belongsTo(ImportSource::class);
    }

    public function lastSeenImport(): BelongsTo
    {
        return $this->belongsTo(Import::class, 'last_seen_import_id');
    }

    public function categories(): MorphToMany
    {
        return $this->morphToMany(Category::class, 'categoryable');
    }

    public function relatedBlogPosts(): BelongsToMany
    {
        return $this->belongsToMany(BlogPost::class, 'blog_post_vacancy');
    }

    public function savedByUsers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'saved_vacancies')->withTimestamps();
    }

    /** @param Builder<Vacancy> $query */
    public function scopeWithSavedStateFor(Builder $query, ?User $user): Builder
    {
        if ($user === null) {
            return $query;
        }

        return $query->withExists([
            'savedByUsers as is_saved' => fn (Builder $query) => $query->whereKey($user->getKey()),
        ]);
    }

    /** @param Builder<Vacancy> $query */
    public function scopeWithCommercialPriority(Builder $query): Builder
    {
        return app(VacancyCommercialPriority::class)->addSelects($query);
    }

    /** @return array{package: int, company: int, vacancy: int, effective: int} */
    public function commercialPriorityComponents(): array
    {
        return app(VacancyCommercialPriority::class)->components($this);
    }

    /**
     * Limit vacancies to those that are currently available on public surfaces.
     *
     * Published records created before publication normalization may still have
     * a null publication timestamp and remain immediately public. A deadline is
     * the final application moment; expiry is the listing's active-until moment.
     * Under the current MVP rule either elapsed boundary removes the Vacancy from
     * public surfaces. Null values mean that boundary has not been configured.
     *
     * @param  Builder<Vacancy>  $query
     * @return Builder<Vacancy>
     */
    public function scopePubliclyVisible(Builder $query): Builder
    {
        $now = now();

        return $query
            ->where('status', VacancyStatus::Active->value)
            ->where('is_filled', false)
            ->where(fn (Builder $query) => $query
                ->whereNull('published_at')
                ->orWhere('published_at', '<=', $now))
            ->where(fn (Builder $query) => $query
                ->whereNull('deadline_at')
                ->orWhere('deadline_at', '>=', $now))
            ->where(fn (Builder $query) => $query
                ->whereNull('expires_at')
                ->orWhere('expires_at', '>=', $now));
    }

    /** @param Builder<Vacancy> $query */
    public function scopeWithComparableMonthlySalary(Builder $query): Builder
    {
        return $query
            ->where('salary_currency', 'EUR')
            ->whereIn('salary_period', [CompensationPeriod::Month->value, CompensationPeriod::Year->value])
            ->where(fn (Builder $query) => $query->where('salary_min', '>', 0)->orWhere('salary_max', '>', 0))
            ->where(fn (Builder $query) => $query->whereNull('salary_min')->orWhere('salary_min', '>', 0))
            ->where(fn (Builder $query) => $query->whereNull('salary_max')->orWhere('salary_max', '>', 0))
            ->where(fn (Builder $query) => $query->whereNull('salary_min')->orWhereNull('salary_max')->orWhereColumn('salary_min', '<=', 'salary_max'));
    }

    /** @param Builder<Vacancy> $query */
    public function scopeWithComparableHourlyRate(Builder $query): Builder
    {
        return $query
            ->where('rate_currency', 'EUR')
            ->where('rate_period', CompensationPeriod::Hour->value)
            ->where(fn (Builder $query) => $query->where('rate_min', '>', 0)->orWhere('rate_max', '>', 0))
            ->where(fn (Builder $query) => $query->whereNull('rate_min')->orWhere('rate_min', '>', 0))
            ->where(fn (Builder $query) => $query->whereNull('rate_max')->orWhere('rate_max', '>', 0))
            ->where(fn (Builder $query) => $query->whereNull('rate_min')->orWhereNull('rate_max')->orWhereColumn('rate_min', '<=', 'rate_max'));
    }

    /** @param Builder<Vacancy> $query */
    public function scopeWithComparableHourlyWage(Builder $query): Builder
    {
        return $query
            ->where('salary_currency', 'EUR')
            ->where('salary_period', CompensationPeriod::Hour->value)
            ->where(fn (Builder $query) => $query->where('salary_min', '>', 0)->orWhere('salary_max', '>', 0))
            ->where(fn (Builder $query) => $query->whereNull('salary_min')->orWhere('salary_min', '>', 0))
            ->where(fn (Builder $query) => $query->whereNull('salary_max')->orWhere('salary_max', '>', 0))
            ->where(fn (Builder $query) => $query->whereNull('salary_min')->orWhereNull('salary_max')->orWhereColumn('salary_min', '<=', 'salary_max'));
    }

    public function hasComparableMonthlySalary(): bool
    {
        return $this->salary_currency === 'EUR'
            && in_array($this->salary_period, [CompensationPeriod::Month, CompensationPeriod::Year], true)
            && $this->validPositiveRange($this->salary_min, $this->salary_max);
    }

    public function hasComparableHourlyRate(): bool
    {
        return $this->rate_currency === 'EUR'
            && $this->rate_period === CompensationPeriod::Hour
            && $this->validPositiveRange($this->rate_min, $this->rate_max);
    }

    public function hasComparableHourlyWage(): bool
    {
        return $this->salary_currency === 'EUR'
            && $this->salary_period === CompensationPeriod::Hour
            && $this->validPositiveRange($this->salary_min, $this->salary_max);
    }

    public function vacancy_url(): string
    {
        return '/vacatures/'.$this->slug;
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function compensationLabel(): ?string
    {
        if ($this->salary_min !== null || $this->salary_max !== null) {
            $period = match ($this->salary_period) {
                CompensationPeriod::Month, CompensationPeriod::Year => match ($this->salary_basis) {
                    SalaryBasis::GrossFullTimeEquivalent => ' bruto'.$this->periodSuffix($this->salary_period).' (o.b.v. fulltime)',
                    SalaryBasis::GrossOfferedHours => ' bruto'.$this->periodSuffix($this->salary_period).' (voor aangeboden uren)',
                    default => $this->periodSuffix($this->salary_period),
                },
                CompensationPeriod::Hour => ' bruto per uur',
                default => $this->periodSuffix($this->salary_period),
            };

            return $this->formattedRange('Salarisindicatie', $this->salary_min, $this->salary_max, $this->salary_currency).$period;
        }

        if ($this->rate_min !== null || $this->rate_max !== null) {
            $label = $this->rate_period === CompensationPeriod::Hour ? 'Uurtarief' : 'Tariefindicatie';

            return $this->formattedRange($label, $this->rate_min, $this->rate_max, $this->rate_currency).$this->periodSuffix($this->rate_period);
        }

        return null;
    }

    public function compensationSummary(): ?string
    {
        if ($this->salary_min !== null || $this->salary_max !== null) {
            $period = match ($this->salary_period) {
                CompensationPeriod::Month, CompensationPeriod::Year => match ($this->salary_basis) {
                    SalaryBasis::GrossFullTimeEquivalent, SalaryBasis::GrossOfferedHours => ' bruto'.$this->periodSuffix($this->salary_period),
                    default => $this->periodSuffix($this->salary_period),
                },
                CompensationPeriod::Hour => ' bruto per uur',
                default => $this->periodSuffix($this->salary_period),
            };

            return 'Salaris: '.$this->formattedCompactRange($this->salary_min, $this->salary_max, $this->salary_currency).$period;
        }

        if ($this->rate_min !== null || $this->rate_max !== null) {
            $label = $this->rate_period === CompensationPeriod::Hour ? 'Uurtarief' : 'Tarief';

            return $label.': '.$this->formattedCompactRange($this->rate_min, $this->rate_max, $this->rate_currency)
                .$this->periodSuffix($this->rate_period);
        }

        return null;
    }

    public function applicationDeadlineLabel(): ?string
    {
        if ($this->deadline_at === null) {
            return null;
        }

        if ($this->deadline_at->format('H:i:s') === '23:59:59') {
            return 'Solliciteren kan tot en met '.$this->deadline_at->translatedFormat('j F Y');
        }

        return 'Solliciteren kan tot '.$this->deadline_at->translatedFormat('j F Y').' om '.$this->deadline_at->format('H:i');
    }

    public function actualWorkplaceLabel(): ?string
    {
        $parts = array_filter([$this->workplace_city, $this->workplace_country]);

        return $parts === [] ? null : implode(', ', $parts);
    }

    private function formattedRange(string $label, ?int $minimum, ?int $maximum, ?string $currency): string
    {
        $prefix = strtoupper((string) $currency) === 'EUR' ? '€' : (filled($currency) ? strtoupper($currency).' ' : '');

        return match (true) {
            $minimum !== null && $maximum !== null => $label.': '.$prefix.number_format($minimum, 0, ',', '.').' – '.$prefix.number_format($maximum, 0, ',', '.'),
            $minimum !== null => $label.' vanaf '.$prefix.number_format($minimum, 0, ',', '.'),
            default => $label.' tot '.$prefix.number_format((int) $maximum, 0, ',', '.'),
        };
    }

    private function formattedCompactRange(?int $minimum, ?int $maximum, ?string $currency): string
    {
        $prefix = strtoupper((string) $currency) === 'EUR'
            ? '€ '
            : (filled($currency) ? strtoupper($currency).' ' : '');
        $format = fn (int $amount): string => $prefix.number_format($amount, 0, ',', '.');

        return match (true) {
            $minimum !== null && $maximum !== null => $format($minimum).' tot '.$format($maximum),
            $minimum !== null => 'Vanaf '.$format($minimum),
            default => 'Tot '.$format((int) $maximum),
        };
    }

    private function periodSuffix(?CompensationPeriod $period): string
    {
        return $period === null ? '' : ' '.mb_strtolower($period->getLabel());
    }

    private function validPositiveRange(?int $minimum, ?int $maximum): bool
    {
        return ($minimum !== null || $maximum !== null)
            && ($minimum === null || $minimum > 0)
            && ($maximum === null || $maximum > 0)
            && ($minimum === null || $maximum === null || $minimum <= $maximum);
    }
}
