<?php

use App\Enums\ApplicationMode;
use App\Enums\CategoryType;
use App\Enums\CompanyStatus;
use App\Enums\VacancySource;
use App\Enums\VacancyStatus;
use App\Models\Category;
use App\Models\Company;
use App\Models\Vacancy;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    Carbon::setTestNow('2026-08-18 12:00:00');
});

afterEach(function () {
    Carbon::setTestNow();
});

function publicDetailVacancy(array $attributes = []): Vacancy
{
    return Vacancy::factory()->create([
        'company_id' => Company::factory()->state(['status' => CompanyStatus::Active]),
        'status' => VacancyStatus::Active,
        'source' => VacancySource::Manual,
        'is_filled' => false,
        'published_at' => now()->subDay(),
        'deadline_at' => now()->addWeek(),
        'expires_at' => now()->addMonth(),
        'description' => '<p>Een inhoudelijke vacaturebeschrijving.</p>',
        ...$attributes,
    ]);
}

test('a publicly visible vacancy resolves by its canonical slug and renders its content', function () {
    $vacancy = publicDetailVacancy([
        'title' => 'Senior accountmanager',
        'location' => 'Utrecht',
        'application_url' => 'https://example.test/solliciteren',
        'application_mode' => ApplicationMode::External,
    ]);
    $vacancy->company->update(['name' => 'Commercieel Collectief', 'tagline' => 'Groeien met commercieel talent']);

    $this->get(route('vacancies.show', $vacancy))
        ->assertOk()
        ->assertSee('Senior accountmanager')
        ->assertSee('Commercieel Collectief')
        ->assertSee('Utrecht')
        ->assertSee('Een inhoudelijke vacaturebeschrijving.')
        ->assertSee(route('bedrijven.show', $vacancy->company), false)
        ->assertSee(route('vacancies.apply.external', $vacancy), false)
        ->assertDontSee('https://example.test/solliciteren', false)
        ->assertSee('Solliciteren kan tot 25 augustus 2026 om 12:00')
        ->assertDontSee('1 openstaande vacature');
});

test('non-public vacancies and unknown slugs return 404', function (array $attributes) {
    $vacancy = publicDetailVacancy($attributes);

    $this->get(route('vacancies.show', $vacancy))->assertNotFound();
})->with([
    'draft' => [['status' => VacancyStatus::Draft]],
    'filled' => [['is_filled' => true]],
    'expired' => [['expires_at' => Carbon::parse('2026-08-17 12:00:00')]],
    'deadline passed' => [['deadline_at' => Carbon::parse('2026-08-17 12:00:00')]],
    'future publication' => [['published_at' => now()->addSecond()]],
]);

test('an unknown vacancy slug returns 404', function () {
    $this->get('/vacatures/onbekende-vacature')->assertNotFound();
});

test('the detail renders structured taxonomy tags and media-backed company branding', function () {
    config(['filesystems.disks.vacancy-branding-test' => [
        'driver' => 'local',
        'root' => storage_path('framework/testing/disks/vacancy-branding-test'),
    ]]);
    Storage::fake('vacancy-branding-test');
    $vacancy = publicDetailVacancy(['title' => 'Marketing specialist']);
    $vacancy->company->addMedia(UploadedFile::fake()->image('logo.png'))->toMediaCollection('logo', 'vacancy-branding-test');

    $categories = collect([
        Category::factory()->create(['name' => 'Fulltime', 'type' => CategoryType::employment_type]),
        Category::factory()->create(['name' => 'Hybride', 'type' => CategoryType::workplace]),
        Category::factory()->create(['name' => 'IT', 'type' => CategoryType::sector]),
        Category::factory()->create(['name' => 'Marketing', 'type' => CategoryType::function_area]),
        Category::factory()->create(['name' => 'Retail', 'type' => CategoryType::sector]),
        Category::factory()->create(['name' => 'Sales', 'type' => CategoryType::function_area]),
        Category::factory()->create(['name' => 'Medior', 'type' => CategoryType::experience]),
        Category::factory()->create(['name' => 'Hbo', 'type' => CategoryType::qualification]),
    ]);
    $vacancy->categories()->attach($categories->pluck('id'));
    $vacancy->syncTags(['AI', 'Content']);

    $response = $this->get(route('vacancies.show', $vacancy))
        ->assertOk()
        ->assertSee('Dienstverband')
        ->assertSee('Fulltime')
        ->assertSee('Werklocatie')
        ->assertSee('Hybride')
        ->assertSee('Meer vacatures in sector')
        ->assertSee('Meer vacatures in functiegebied')
        ->assertSee('Ervaring')
        ->assertSee('Opleidingsniveau')
        ->assertSee('Hbo')
        ->assertSee('data-vacancy-taxonomy-badges', false)
        ->assertSee('data-vacancy-free-tags', false)
        ->assertSee('#AI')
        ->assertSee('#Content')
        ->assertSee('Logo van '.$vacancy->company->name);

    $response->assertSee('Ontdek vergelijkbare vacatures');

    foreach ($categories->filter(fn (Category $category) => $category->publicVacancyUrl() !== null) as $category) {
        $url = $category->publicVacancyUrl();
        expect(substr_count($response->getContent(), 'href="'.$url.'"'))->toBe(1);
        $this->get($url)->assertOk()->assertSee($vacancy->title);
    }
});

test('the public detail uses the editorial panel and accessible canonical sharing controls', function () {
    $vacancy = publicDetailVacancy(['title' => 'Deelbare vacature', 'is_featured' => true]);
    $url = route('vacancies.show', $vacancy);

    $this->get($url)
        ->assertOk()
        ->assertSee('data-vacancy-description-panel', false)
        ->assertSee('rounded-[4px]', false)
        ->assertSee('data-vacancy-share-controls', false)
        ->assertSee('aria-label="Delen op LinkedIn"', false)
        ->assertSee('aria-label="Link kopiëren"', false)
        ->assertSee('Link gekopieerd')
        ->assertSee(urlencode($url), false)
        ->assertSee('Uitgelichte vacature');
});

test('null optional fields do not render a fake deadline and email is a supported application destination', function () {
    $vacancy = publicDetailVacancy([
        'deadline_at' => null,
        'application_url' => null,
        'application_email' => 'solliciteren@example.test',
        'application_mode' => ApplicationMode::Email,
        'salary_min' => null,
        'salary_max' => null,
        'rate_min' => null,
        'rate_max' => null,
    ]);

    $response = $this->get(route('vacancies.show', $vacancy))
        ->assertOk()
        ->assertDontSee('Solliciteren vóór:')
        ->assertDontSee('mailto:solliciteren@example.test', false);

    expect(substr_count($response->getContent(), 'href="'.route('vacancies.apply.email', $vacancy).'"'))->toBe(3);
});

test('related vacancies include only other publicly visible vacancies at the same company', function () {
    $vacancy = publicDetailVacancy();
    $visible = Vacancy::factory()->create([
        'company_id' => $vacancy->company_id,
        'title' => 'Andere open vacature',
        'status' => VacancyStatus::Active,
        'is_filled' => false,
        'published_at' => now(),
        'deadline_at' => now()->addWeek(),
        'expires_at' => now()->addMonth(),
    ]);
    Vacancy::factory()->create(['company_id' => $vacancy->company_id, 'title' => 'Verborgen gerelateerde vacature', 'status' => VacancyStatus::Draft]);

    $this->get(route('vacancies.show', $vacancy))
        ->assertOk()
        ->assertSee('Gerelateerde vacatures')
        ->assertSee($visible->title)
        ->assertSee('data-related-vacancy-card', false)
        ->assertSee('data-related-vacancy-bookmark', false)
        ->assertDontSee('data-more-related-vacancies', false)
        ->assertDontSee('Verborgen gerelateerde vacature');
});

test('related overflow links to a covering archive and counts only public matches after six cards', function (CategoryType $type) {
    $vacancy = publicDetailVacancy();
    $category = Category::factory()->create(['type' => $type]);
    $vacancy->categories()->attach($category);

    $related = collect(range(1, 7))->map(function (int $number) use ($vacancy, $category) {
        $candidate = publicDetailVacancy([
            'company_id' => $number === 1 ? Company::factory()->state(['status' => CompanyStatus::Active]) : $vacancy->company_id,
            'title' => 'Extra vacature '.$number,
            'is_featured' => false,
        ]);
        $candidate->categories()->attach($category);

        return $candidate;
    });

    foreach ([
        ['published_at' => now()->addDay()],
        ['expires_at' => now()->subDay()],
        ['is_filled' => true],
        ['company_id' => Company::factory()->state(['status' => CompanyStatus::Draft])],
    ] as $attributes) {
        publicDetailVacancy(['company_id' => $vacancy->company_id, ...$attributes])->categories()->attach($category);
    }

    $other = publicDetailVacancy(['company_id' => $vacancy->company_id]);
    $other->delete();

    $detailUrl = route('vacancies.show', $vacancy);
    $this->get($detailUrl)->assertOk()
        ->assertViewHas('relatedVacancies', fn ($cards) => $cards->modelKeys() === $related->reverse()->take(6)->pluck('id')->all())
        ->assertViewHas('moreRelatedVacancies', ['url' => $category->publicVacancyUrl(), 'count' => 1])
        ->assertSee('+1 meer vacatures bekijken');
    $this->get($category->publicVacancyUrl())->assertOk()->assertSee($related->first()->title);

    $related->last()->update(['is_filled' => true]);
    $this->get($detailUrl)->assertOk()->assertDontSee('data-more-related-vacancies', false);
})->with([CategoryType::sector, CategoryType::function_area]);

test('related overflow uses a company filter when it covers all matches and a general link for mixed results', function () {
    $vacancy = publicDetailVacancy();
    $sector = Category::factory()->create(['type' => CategoryType::sector]);
    $vacancy->categories()->attach($sector);
    foreach (range(1, 7) as $number) {
        publicDetailVacancy(['company_id' => $vacancy->company_id, 'title' => 'Vacature bij dit bedrijf '.$number]);
    }

    $detailUrl = route('vacancies.show', $vacancy);
    $companyUrl = route('vacancies.index', ['bedrijf' => $vacancy->company->slug]);
    $this->get($detailUrl)->assertOk()
        ->assertViewHas('moreRelatedVacancies', ['url' => $companyUrl, 'count' => 1]);
    $this->get($companyUrl)->assertOk()->assertSee('Vacature bij dit bedrijf 1');

    publicDetailVacancy()->categories()->attach($sector);
    $this->get($detailUrl)->assertOk()
        ->assertViewHas('moreRelatedVacancies', ['url' => route('vacancies.index'), 'count' => null])
        ->assertSee('Bekijk meer vacatures')
        ->assertDontSee('+2 meer vacatures bekijken');
});

test('the related vacancy section is absent when there are no relevant vacancies', function () {
    $vacancy = publicDetailVacancy();
    Vacancy::factory()->create([
        'company_id' => Company::factory()->state(['status' => CompanyStatus::Active]),
        'status' => VacancyStatus::Active,
        'is_filled' => false,
        'published_at' => now(),
        'deadline_at' => now()->addWeek(),
        'expires_at' => now()->addMonth(),
    ]);

    $this->get(route('vacancies.show', $vacancy))
        ->assertOk()
        ->assertDontSee('Gerelateerde vacatures')
        ->assertDontSee('data-related-vacancy-card', false);
});

test('the company sidebar counts only other currently public vacancies', function () {
    $vacancy = publicDetailVacancy();
    Vacancy::factory()->create([
        'company_id' => $vacancy->company_id,
        'status' => VacancyStatus::Active,
        'is_filled' => false,
        'published_at' => now()->subHour(),
        'deadline_at' => now()->addWeek(),
        'expires_at' => now()->addMonth(),
    ]);
    Vacancy::factory()->create([
        'company_id' => $vacancy->company_id,
        'status' => VacancyStatus::Draft,
    ]);
    Vacancy::factory()->create([
        'company_id' => $vacancy->company_id,
        'status' => VacancyStatus::Active,
        'is_filled' => true,
    ]);
    Vacancy::factory()->create([
        'company_id' => $vacancy->company_id,
        'status' => VacancyStatus::Active,
        'expires_at' => now()->subMinute(),
    ]);

    $this->get(route('vacancies.show', $vacancy))
        ->assertOk()
        ->assertSee('2 openstaande vacatures');
});
