<?php

use App\Actions\Orders\CreateOrder;
use App\Actions\Payments\ConfirmPayment;
use App\Enums\AdvertisingPackage;
use App\Enums\CategoryType;
use App\Enums\CompanyStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\VacancySource;
use App\Enums\VacancyStatus;
use App\Models\Category;
use App\Models\Company;
use App\Models\Package;
use App\Models\Payment;
use App\Models\Vacancy;
use App\Support\Vacancies\VacancyFilterOptions;
use App\Support\Vacancies\VacancySearch;
use Database\Seeders\PackageSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->travelTo(now()->startOfSecond());
    $this->seed(PackageSeeder::class);
});

function exposureVacancy(array $attributes = [], ?Company $company = null): Vacancy
{
    return Vacancy::factory()->for($company ?? Company::factory()->create(['status' => CompanyStatus::Active]))->create([
        'title' => 'Exposure '.fake()->unique()->numerify('######'),
        'source' => VacancySource::Manual,
        'import_source_id' => null,
        'status' => VacancyStatus::Active,
        'published_at' => now()->subDay(),
        'deadline_at' => null,
        'expires_at' => null,
        'commercial_priority_adjustment' => 0,
        'is_featured' => false,
        'is_filled' => false,
        ...$attributes,
    ]);
}

function exposurePlacement(AdvertisingPackage $package = AdvertisingPackage::Superior): Vacancy
{
    $vacancy = exposureVacancy(['status' => VacancyStatus::Draft, 'placement_package' => $package]);
    $order = app(CreateOrder::class)->execute($vacancy->company->user, $vacancy->company, [[
        'package' => $package,
        'vacancy' => $vacancy,
    ]], OrderStatus::PendingPayment);
    $payment = Payment::factory()->for($order)->create([
        'amount_cents' => $order->total_cents,
        'currency' => $order->currency,
        'status' => PaymentStatus::Pending,
    ]);
    app(ConfirmPayment::class)->execute($payment, providerAuthoritative: true);

    return $vacancy->fresh();
}

function exposureQuery(string $sort = 'aanbevolen')
{
    return app(VacancySearch::class)->query(app(VacancyFilterOptions::class)->emptyFilters(), $sort);
}

test('Standard and Superior only supply their snapshotted benefits during activated public entitlement', function (AdvertisingPackage $package, int $priority, bool $featured): void {
    $vacancy = exposurePlacement($package);
    $credit = $vacancy->placementCredits()->sole();

    expect($vacancy->commercialPriorityComponents()['package'])->toBe(0)
        ->and($vacancy->isEffectivelyFeatured())->toBeFalse()
        ->and($credit->activated_at)->toBeNull()
        ->and($credit->benefits_snapshot['includes_featured'])->toBe($featured);

    $vacancy->update(['status' => VacancyStatus::Active]);
    $ranked = exposureQuery()->findOrFail($vacancy->id);

    expect($ranked->commercialPriorityComponents())->toBe(['package' => $priority, 'company' => 0, 'vacancy' => 0, 'effective' => $priority])
        ->and($ranked->isEffectivelyFeatured())->toBe($featured)
        ->and($vacancy->fresh()->isEffectivelyFeatured())->toBe($featured)
        ->and($vacancy->fresh()->is_featured)->toBeFalse();

    $this->get(route('vacancies.index'))->assertOk()->assertSee('data-card-tier="'.($featured ? 'featured' : 'standard').'"', false);
    if ($featured) {
        $this->get(route('vacancies.show', $vacancy))->assertOk()->assertSee('Uitgelicht');
    }

    Package::query()->where('slug', $package->value)->update(['includes_featured' => ! $featured, 'commercial_priority' => 900]);
    expect(exposureQuery()->findOrFail($vacancy->id)->commercialPriorityComponents()['package'])->toBe($priority)
        ->and($vacancy->fresh()->isEffectivelyFeatured())->toBe($featured);
})->with([
    'Standard' => [AdvertisingPackage::Standard, 0, false],
    'Superior' => [AdvertisingPackage::Superior, 20, true],
]);

test('invalid credits immediately lose score and featured benefit in SQL and direct presentation', function (string $state): void {
    $vacancy = exposurePlacement();
    $vacancy->update(['status' => VacancyStatus::Active]);
    $credit = $vacancy->placementCredits()->sole();
    $credit->update(match ($state) {
        'expired' => ['expires_at' => now()->subSecond()],
        'reversed' => ['reversed_at' => now()],
        'review' => ['review_required_at' => now()],
        'unactivated' => ['activated_at' => null],
        'scheduled' => ['activated_at' => now()->addMinute()],
        'missing benefit' => ['benefits_snapshot' => []],
        'wrong Company' => ['company_id' => Company::factory()->create()->id],
    });
    $ranked = exposureQuery()->findOrFail($vacancy->id);
    expect($ranked->commercialPriorityComponents()['package'])->toBe($state === 'missing benefit' ? 20 : 0)
        ->and($ranked->isEffectivelyFeatured())->toBeFalse()
        ->and($vacancy->fresh()->isEffectivelyFeatured())->toBeFalse();
    $this->get(route('vacancies.index'))->assertOk()->assertDontSee('data-card-tier="featured"', false);
})->with(['expired', 'reversed', 'review', 'unactivated', 'scheduled', 'missing benefit', 'wrong Company']);

test('cosmetic historical featured is preserved without priority and Superior is never compensated twice', function (): void {
    $featured = exposurePlacement();
    $featured->update(['status' => VacancyStatus::Active, 'published_at' => now()->subDays(10)]);
    $new = exposureVacancy(['published_at' => now(), 'is_featured' => true]);
    $ordinaryHigh = exposureVacancy(['published_at' => now()->subDays(20), 'commercial_priority_adjustment' => 21]);
    expect(exposureQuery()->get()->modelKeys())->toBe([$ordinaryHigh->id, $featured->id, $new->id])
        ->and($new->commercialPriorityComponents()['effective'])->toBe(0);

    // Featured is already supplied by the package score: equal effective scores use dates.
    $new->update(['commercial_priority_adjustment' => 20, 'is_featured' => false]);
    expect(exposureQuery()->get()->modelKeys())->toBe([$ordinaryHigh->id, $new->id, $featured->id]);
    $featured->update(['is_featured' => true]);
    $featured->placementCredits()->update(['review_required_at' => now()]);
    expect($featured->fresh()->isEffectivelyFeatured())->toBeTrue()
        ->and($featured->fresh()->commercialPriorityComponents()['package'])->toBe(0);
});

test('banner scheduling controls default priority before pagination while explicit modes keep their own order', function (): void {
    $oldBanner = exposureVacancy(['title' => 'Zebra banner', 'promotional_banner_enabled' => true, 'published_at' => now()->subWeek(), 'deadline_at' => now()->addWeek()]);
    $ordinary = exposureVacancy(['title' => 'Alfa ordinary', 'published_at' => now(), 'deadline_at' => now()->addDay(), 'commercial_priority_adjustment' => 1000]);
    $scheduled = exposureVacancy(['title' => 'Midden scheduled', 'promotional_banner_enabled' => true, 'promotional_banner_starts_at' => now()->addSecond(), 'published_at' => now()->subDay(), 'deadline_at' => now()->addDays(3)]);

    expect(exposureQuery()->get()->modelKeys())->toBe([$oldBanner->id, $ordinary->id, $scheduled->id])
        ->and(exposureQuery('nieuwste')->get()->modelKeys())->toBe([$ordinary->id, $scheduled->id, $oldBanner->id])
        ->and(exposureQuery('deadline')->get()->modelKeys())->toBe([$ordinary->id, $scheduled->id, $oldBanner->id])
        ->and(exposureQuery('az')->get()->modelKeys())->toBe([$ordinary->id, $scheduled->id, $oldBanner->id]);
    $oldBanner->update(['promotional_banner_ends_at' => now()->subSecond()]);
    expect(exposureQuery()->first()->id)->toBe($ordinary->id);
    $oldBanner->update(['promotional_banner_ends_at' => now(), 'promotional_banner_starts_at' => now()]);
    expect(exposureQuery()->first()->id)->toBe($oldBanner->id);

    $rows = collect(range(1, 25))->map(fn () => exposureVacancy(['promotional_banner_enabled' => true, 'published_at' => now()]));
    $expected = $rows->reverse()->pluck('id')->push($oldBanner->id, $ordinary->id, $scheduled->id)->all();
    $pages = collect(range(1, 3))->flatMap(fn ($page) => exposureQuery()->paginate(12, ['*'], 'page', $page)->getCollection()->modelKeys());
    expect($pages->all())->toBe($expected)->and($pages->unique())->toHaveCount(28);
});

test('missing invalid and canonical sorts select Aanbevolen while Nieuwste stays explicit', function (mixed $sort): void {
    $query = $sort === null ? [] : ['sort' => $sort];
    expect(app(VacancySearch::class)->sort(Request::create('/vacatures', 'GET', $query)))->toBe('aanbevolen');
    $this->get(route('vacancies.index', $query))->assertOk()->assertViewHas('sort', 'aanbevolen')
        ->assertSee('<option value="aanbevolen" selected>Aanbevolen</option>', false);
})->with([null, 'ongeldig', 'aanbevolen', [['bad']]]);

test('homepage typed archives and live search share recommended ordering and filtered eligibility', function (string $type): void {
    $category = Category::factory()->create(['type' => CategoryType::from($type)]);
    $banner = exposureVacancy(['promotional_banner_enabled' => true, 'location' => 'Utrecht']);
    $superior = exposurePlacement();
    $superior->update(['status' => VacancyStatus::Active, 'published_at' => now()->subWeek(), 'location' => 'Utrecht']);
    $ordinary = exposureVacancy(['published_at' => now(), 'location' => 'Utrecht']);
    $outside = exposureVacancy(['promotional_banner_enabled' => true, 'location' => 'Amsterdam']);
    foreach ([$banner, $superior, $ordinary] as $vacancy) {
        $vacancy->categories()->attach($category);
    }
    $urls = [route('vacancies.index'), route('home'), $category->publicVacancyUrl()];
    foreach ($urls as $url) {
        foreach ([[], ['X-SMV-Search-Results' => '1']] as $headers) {
            $this->flushHeaders()->withHeaders($headers)->get($url.'?locatie=Utrecht')
                ->assertOk()->assertSeeInOrder([$banner->title, $superior->title, $ordinary->title])
                ->assertDontSee($outside->title)->assertViewHas('sort', 'aanbevolen');
        }
    }
})->with([CategoryType::sector->value, CategoryType::function_area->value]);

test('banner and featured benefits never bypass Vacancy or Company visibility', function (string $restriction): void {
    $vacancy = exposurePlacement();
    $vacancy->update(['status' => VacancyStatus::Active, 'promotional_banner_enabled' => true]);
    if ($restriction === 'company') {
        $vacancy->company->update(['status' => CompanyStatus::Pending]);
    } elseif ($restriction === 'deleted') {
        $vacancy->delete();
    } else {
        $vacancy->update(match ($restriction) {
            'draft' => ['status' => VacancyStatus::Draft],
            'filled' => ['is_filled' => true],
            'expired' => ['expires_at' => now()->subSecond()],
            'deadline' => ['deadline_at' => now()->subSecond()],
            'scheduled' => ['published_at' => now()->addSecond()],
        });
    }
    expect(exposureQuery()->count())->toBe(0)
        ->and($vacancy->fresh()?->isEffectivelyFeatured() ?? false)->toBeFalse()
        ->and($vacancy->isPromotionalBannerActive())->toBeFalse();
    $this->get(route('vacancies.index'))->assertOk()->assertDontSee($vacancy->title);
})->with(['company', 'deleted', 'draft', 'filled', 'expired', 'deadline', 'scheduled']);

test('mixed results render each banner outside card grids and preserve semantic query order', function (): void {
    $first = exposureVacancy(['published_at' => now()]);
    $banner = exposureVacancy(['promotional_banner_enabled' => true, 'published_at' => now()->subDay()]);
    $last = exposureVacancy(['published_at' => now()->subDays(2)]);
    foreach (['aanbevolen', 'nieuwste'] as $sort) {
        $response = $this->get(route('vacancies.index', ['sort' => $sort]))->assertOk();
        $response->assertSeeInOrder($sort === 'aanbevolen' ? [$banner->title, $first->title, $last->title] : [$first->title, $banner->title, $last->title]);
        $document = new DOMDocument;
        @$document->loadHTML('<?xml encoding="utf-8" ?>'.$response->getContent());
        $xpath = new DOMXPath($document);
        expect($xpath->query('//*[@data-vacancy-card-grid]//*[@data-promotional-vacancy-banner]'))->toHaveCount(0)
            ->and($xpath->query('//*[@data-vacancy-result-list]/*[@data-promotional-vacancy-banner]'))->toHaveCount(1)
            ->and($xpath->query('//*[@data-vacancy-card]'))->toHaveCount(2)
            ->and(substr_count($response->getContent(), $banner->title))->toBe(1);
    }
});

test('sort state survives filter removal pagination and SEO canonical handling', function (): void {
    config(['app.env' => 'production']);
    foreach (range(1, 14) as $number) {
        exposureVacancy(['location' => 'Utrecht']);
    }
    $response = $this->get(route('vacancies.index', ['locatie' => 'Utrecht', 'sort' => 'nieuwste']))
        ->assertOk()->assertViewHas('sort', 'nieuwste')
        ->assertSee('<option value="nieuwste" selected>Nieuwste</option>', false)
        ->assertViewHas('seoRobots', 'noindex, follow')
        ->assertViewHas('seoCanonical', route('vacancies.index'));
    expect($response->viewData('activeFilters')[0]['url'])->toBe(route('vacancies.index', ['sort' => 'nieuwste']))
        ->and($response->viewData('vacancies')->nextPageUrl())->toContain('sort=nieuwste', 'locatie=Utrecht', 'page=2');
    $this->get(route('vacancies.index', ['sort' => 'aanbevolen', 'page' => 2]))->assertOk()
        ->assertViewHas('seoRobots', 'index, follow')
        ->assertViewHas('seoCanonical', route('vacancies.index', ['page' => 2]));
});

test('listing resolves banner and featured presentation without per-card queries', function (): void {
    foreach (range(1, 15) as $number) {
        exposureVacancy(['promotional_banner_enabled' => $number % 2 === 0]);
    }
    $vacancy = exposurePlacement();
    $vacancy->update(['status' => VacancyStatus::Active]);
    $results = exposureQuery()->get();
    DB::enableQueryLog();
    foreach ($results as $result) {
        $result->isEffectivelyFeatured();
        $result->isPromotionalBannerActive();
    }
    expect(DB::getQueryLog())->toBe([]);
    DB::disableQueryLog();
});
