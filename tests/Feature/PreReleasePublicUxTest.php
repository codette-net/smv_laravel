<?php

use App\Enums\CategoryType;
use App\Enums\CompanyStatus;
use App\Enums\VacancyStatus;
use App\Models\Category;
use App\Models\Company;
use App\Models\Vacancy;
use App\Support\PublicContactLinks;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function uxCompany(): Company
{
    return Company::factory()->create(['status' => CompanyStatus::Active]);
}

function uxVacancy(Company $company, array $attributes = []): Vacancy
{
    return Vacancy::factory()->create([
        'company_id' => $company,
        'status' => VacancyStatus::Active,
        'is_filled' => false,
        'published_at' => now()->subDay(),
        'deadline_at' => now()->addWeek(),
        'expires_at' => now()->addMonth(),
        ...$attributes,
    ]);
}

test('public contact links accept only HTTPS provider destinations', function () {
    config(['smv.contact_links' => [
        'whatsapp' => 'https://wa.me/31612345678',
        'calendly' => 'javascript:alert(1)',
        'linkedin' => 'https://evil.test/linkedin.com/company/smv',
    ]]);

    expect(app(PublicContactLinks::class)->all())->toBe([
        'whatsapp' => 'https://wa.me/31612345678',
        'calendly' => null,
        'linkedin' => null,
    ]);
});

test('official provider URL variants are retained without reading env outside configuration', function () {
    config(['smv.contact_links' => [
        'whatsapp' => 'https://wa.me/message/TESTCODE',
        'calendly' => 'https://calendly.com/smv/kennismaken?month=2026-12',
        'linkedin' => 'https://www.linkedin.com/company/smv/about/',
    ]]);

    expect(app(PublicContactLinks::class)->all())->toBe([
        'whatsapp' => 'https://wa.me/message/TESTCODE',
        'calendly' => 'https://calendly.com/smv/kennismaken?month=2026-12',
        'linkedin' => 'https://www.linkedin.com/company/smv/about/',
    ]);
});

test('escaped illustrative and lookalike provider values fail closed', function () {
    config(['smv.contact_links' => [
        'whatsapp' => 'https\://wa.me/test',
        'calendly' => 'https\://calendly.com/',
        'linkedin' => 'https\://linked-in.com/in/josvelema',
    ]]);

    expect(app(PublicContactLinks::class)->all())->toBe([
        'whatsapp' => null,
        'calendly' => null,
        'linkedin' => null,
    ]);
});

test('public contact links reject provider homepages but accept official personal LinkedIn destinations', function () {
    config(['smv.contact_links' => [
        'whatsapp' => 'https://wa.me/',
        'calendly' => 'https://calendly.com/',
        'linkedin' => 'https://www.linkedin.com/in/personal-profile',
    ]]);

    expect(app(PublicContactLinks::class)->all())->toBe([
        'whatsapp' => null,
        'calendly' => null,
        'linkedin' => 'https://www.linkedin.com/in/personal-profile',
    ]);
});

test('configured contact links are optional and shared by public pages', function () {
    config(['smv.contact_links' => [
        'whatsapp' => 'https://wa.me/31612345678',
        'calendly' => 'https://calendly.com/smv/kennismaken',
        'linkedin' => 'https://www.linkedin.com/company/smv',
    ]]);

    $this->get(route('home'))->assertOk()
        ->assertSee('aria-label="Contact via WhatsApp', false)
        ->assertSee('aria-label="Volg SMV op LinkedIn', false)
        ->assertSee('https://calendly.com/smv/kennismaken', false);
    $this->get(route('contact'))->assertOk()->assertSee('Liever direct contact?')->assertSee('Plan een gesprek')
        ->assertSee('https://wa.me/31612345678', false)->assertSee('https://calendly.com/smv/kennismaken', false);
    $this->get(route('about'))->assertOk()->assertSee('calendly.com/smv/kennismaken', false);
});

test('sector and function area archives are type scoped composable and SEO aware', function () {
    config(['app.env' => 'production']);
    $company = uxCompany();
    $sector = Category::factory()->create(['name' => 'Technologie', 'type' => CategoryType::sector]);
    $child = Category::factory()->create(['name' => 'SaaS', 'type' => CategoryType::sector, 'parent_id' => $sector]);
    $function = Category::factory()->create(['name' => 'Sales', 'type' => CategoryType::function_area]);
    $other = Category::factory()->create(['name' => 'Marketing', 'type' => CategoryType::function_area]);
    $matching = uxVacancy($company, ['title' => 'SaaS salesfunctie', 'location' => 'Utrecht']);
    $matching->categories()->attach([$child->id, $function->id]);
    uxVacancy($company, ['title' => 'Andere functie', 'location' => 'Amsterdam'])->categories()->attach($other);
    uxVacancy($company, ['title' => 'Niet gepubliceerd', 'status' => VacancyStatus::Draft])->categories()->attach([$sector->id, $function->id]);

    $this->get(route('vacancies.sectors.show', ['category' => $sector->slug]))
        ->assertOk()->assertSee('Technologie vacatures')->assertSee('1 vacature gevonden')->assertSee('SaaS salesfunctie')->assertSee('>Technologie<', false)->assertDontSee('Andere functie')->assertDontSee('Niet gepubliceerd')
        ->assertSee('<link rel="canonical" href="'.route('vacancies.sectors.show', ['category' => $sector->slug]).'">', false);

    $this->get(route('vacancies.function-areas.show', ['category' => $function->slug, 'locatie' => 'Amsterdam']))
        ->assertOk()->assertSee('Geen vacatures gevonden')->assertSee('noindex, follow');

    $this->get('/vacatures/sector/'.$function->slug)->assertNotFound();
});

test('sitemap includes populated category archives and excludes empty archives', function () {
    config(['app.env' => 'production']);
    $company = uxCompany();
    $populated = Category::factory()->create(['name' => 'Publieke sector', 'type' => CategoryType::sector]);
    $child = Category::factory()->create(['name' => 'Publieke subsector', 'type' => CategoryType::sector, 'parent_id' => $populated]);
    $empty = Category::factory()->create(['name' => 'Lege functie', 'type' => CategoryType::function_area]);
    uxVacancy($company)->categories()->attach($child);

    $this->get(route('sitemap'))
        ->assertOk()
        ->assertSee(route('vacancies.sectors.show', ['category' => $populated->slug]), false)
        ->assertSee(route('vacancies.sectors.show', ['category' => $child->slug]), false)
        ->assertDontSee(route('vacancies.function-areas.show', ['category' => $empty->slug]), false);
});

test('empty public category archive has a useful state', function () {
    config(['app.env' => 'production']);
    $empty = Category::factory()->create(['name' => 'Lege sector', 'type' => CategoryType::sector]);

    $this->get(route('vacancies.sectors.show', ['category' => $empty->slug]))
        ->assertOk()->assertSee('Lege sector vacatures')->assertSee('Geen vacatures gevonden')->assertSee('noindex, follow');
});

test('category archive pagination and additional filters retain the archive scope', function () {
    config(['app.env' => 'production']);
    $company = uxCompany();
    $sector = Category::factory()->create(['name' => 'Zakelijke dienstverlening', 'type' => CategoryType::sector]);

    collect(range(1, 13))->each(function (int $number) use ($company, $sector): void {
        uxVacancy($company, [
            'title' => 'Categorie vacature '.$number,
            'location' => $number === 13 ? 'Rotterdam' : 'Utrecht',
            'published_at' => now()->subMinutes($number),
        ])->categories()->attach($sector);
    });
    uxVacancy($company, ['title' => 'Vacature buiten categorie', 'location' => 'Rotterdam']);

    $archiveUrl = route('vacancies.sectors.show', ['category' => $sector->slug]);
    $this->get($archiveUrl.'?page=2')
        ->assertOk()->assertSee('Categorie vacature 13')->assertDontSee('Vacature buiten categorie')
        ->assertSee('<link rel="canonical" href="'.$archiveUrl.'?page=2">', false);

    $this->get($archiveUrl.'?locatie=Rotterdam')
        ->assertOk()->assertSee('Categorie vacature 13')->assertDontSee('Vacature buiten categorie')
        ->assertSee('noindex, follow');
});

test('deadline labels distinguish inclusive date deadlines from exact timestamps', function () {
    $company = uxCompany();
    $inclusive = uxVacancy($company, ['deadline_at' => now()->addDay()->endOfDay()]);
    $exact = uxVacancy($company, ['deadline_at' => now()->addDays(2)->setTime(14, 30)]);

    expect($inclusive->applicationDeadlineLabel())->toStartWith('Solliciteren kan tot en met ')
        ->and($exact->applicationDeadlineLabel())->toContain(' om 14:30');
});
