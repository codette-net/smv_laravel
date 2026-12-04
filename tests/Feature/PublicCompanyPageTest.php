<?php

use App\Enums\CompanyStatus;
use App\Enums\VacancySource;
use App\Enums\VacancyStatus;
use App\Models\Company;
use App\Models\User;
use App\Models\Vacancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

function publicCompany(array $attributes = []): Company
{
    return Company::factory()->create([
        'status' => CompanyStatus::Active,
        ...$attributes,
    ]);
}

function companyVacancy(Company $company, array $attributes = []): Vacancy
{
    return Vacancy::factory()->create([
        'company_id' => $company->id,
        'status' => VacancyStatus::Active,
        'source' => VacancySource::Manual,
        'is_filled' => false,
        'expires_at' => now()->addWeek(),
        ...$attributes,
    ]);
}

test('an active company resolves by its slug and renders its profile', function () {
    $company = publicCompany([
        'name' => 'Voorbeeld Bedrijf',
        'tagline' => 'De beste plek voor commerciële professionals.',
        'description' => 'Een uitgebreid bedrijfsprofiel.',
    ]);

    $this->get(route('bedrijven.show', $company))
        ->assertOk()
        ->assertSee('Voorbeeld Bedrijf')
        ->assertSee('De beste plek voor commerciële professionals.')
        ->assertSee('Een uitgebreid bedrijfsprofiel.');
});

test('unknown, soft-deleted, and non-public companies are not exposed', function () {
    $softDeleted = publicCompany();
    $softDeleted->delete();
    $draft = publicCompany(['status' => CompanyStatus::Draft]);

    $this->get('/bedrijven/onbekend-bedrijf')->assertNotFound();
    $this->get(route('bedrijven.show', $softDeleted))->assertNotFound();
    $this->get(route('bedrijven.show', $draft))->assertNotFound();
});

test('the public company page uses Media Library media and handles missing media', function () {
    Storage::fake('public');
    $withMedia = publicCompany(['name' => 'Bedrijf met logo']);
    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=');
    $withMedia->addMedia(UploadedFile::fake()->createWithContent('logo.png', $png))->toMediaCollection('logo');
    $withMedia->addMedia(UploadedFile::fake()->createWithContent('cover.png', $png))->toMediaCollection('cover');
    $withoutMedia = publicCompany(['name' => 'Bedrijf zonder media']);

    $this->get(route('bedrijven.show', $withMedia))
        ->assertOk()
        ->assertSee('Logo van Bedrijf met logo');
    $this->get(route('bedrijven.show', $withoutMedia))
        ->assertOk()
        ->assertSee('Bedrijf zonder media');
});

test('company profile header has a static fallback and scroll-aware enhancement hook', function () {
    $company = publicCompany(['name' => 'Scrollbaar bedrijf']);

    $this->get(route('bedrijven.show', $company))
        ->assertOk()
        ->assertSee('x-ref="profileSentinel"', false)
        ->assertSee('IntersectionObserver', false)
        ->assertSee("rootMargin: '-64px 0px 0px 0px'", false)
        ->assertSee('motion-reduce:transition-none', false)
        ->assertSee('Scrollbaar bedrijf');
});

test('only current published vacancies are shown for a company', function () {
    $company = publicCompany();
    companyVacancy($company, ['title' => 'Zichtbare vacature']);
    companyVacancy($company, ['title' => 'Concept vacature', 'status' => VacancyStatus::Draft]);
    companyVacancy($company, ['title' => 'Ingevulde vacature', 'is_filled' => true]);
    companyVacancy($company, ['title' => 'Gesloten vacature', 'deadline_at' => now()->subDay()]);
    companyVacancy($company, ['title' => 'Verlopen vacature', 'expires_at' => now()->subDay()]);
    companyVacancy($company, ['title' => 'Geplande vacature', 'published_at' => now()->addDay()]);

    $this->get(route('bedrijven.show', $company))
        ->assertOk()
        ->assertSee('Zichtbare vacature')
        ->assertSee('data-related-vacancy-card', false)
        ->assertSee('data-related-vacancy-bookmark', false)
        ->assertDontSee('Concept vacature')
        ->assertDontSee('Ingevulde vacature')
        ->assertDontSee('Gesloten vacature')
        ->assertDontSee('Verlopen vacature')
        ->assertDontSee('Geplande vacature');
});

test('the company vacancy block uses its fixed heading and links to the full filtered listing when truncated', function () {
    $company = publicCompany(['name' => 'Veel Vacatures BV']);
    collect(range(1, 7))->each(fn (int $number) => companyVacancy($company, [
        'title' => 'Vacature '.$number,
        'is_featured' => false,
        'published_at' => now()->subMinutes($number),
    ]));

    $response = $this->get(route('bedrijven.show', $company));

    $response->assertOk()
        ->assertSee('Vacatures bij dit bedrijf')
        ->assertViewHas('company', fn (Company $viewCompany): bool => $viewCompany->public_vacancies_count === 7)
        ->assertSee(route('vacancies.index', ['bedrijf' => $company->slug]), false)
        ->assertSee('Bekijk alle vacatures bij Veel Vacatures BV')
        ->assertSee('Vacature 1')
        ->assertSee('Vacature 6')
        ->assertDontSee('Vacature 7');
});

test('a company without public vacancies renders an empty state', function () {
    $company = publicCompany();

    $this->get(route('bedrijven.show', $company))
        ->assertOk()
        ->assertSee('Momenteel geen openstaande vacatures.');
});

test('the company sidebar renders vertical social links and the shared saved-company state', function () {
    $company = publicCompany([
        'linkedin_url' => 'https://www.linkedin.com/company/voorbeeld',
        'facebook_url' => 'https://www.facebook.com/voorbeeld',
        'instagram_url' => 'https://www.instagram.com/voorbeeld',
        'video_url' => 'https://www.youtube.com/watch?v=voorbeeld',
    ]);
    $user = User::factory()->create();
    $user->savedCompanies()->attach($company);

    $this->actingAs($user)->get(route('bedrijven.show', $company))
        ->assertOk()
        ->assertSeeInOrder(['LinkedIn', 'Facebook', 'Instagram', 'Video'])
        ->assertSee('aria-label="Verwijder uit bewaarde bedrijven"', false)
        ->assertSee('x-on:submit.prevent="toggle"', false)
        ->assertSee('target="_blank"', false)
        ->assertSee('rel="noopener noreferrer"', false);
});
