<?php

use App\Enums\CompanyStatus;
use App\Enums\CompensationPeriod;
use App\Enums\SalaryBasis;
use App\Enums\VacancyStatus;
use App\Filament\Resources\Vacancies\Pages\EditVacancy;
use App\Models\BlogPost;
use App\Models\Company;
use App\Models\User;
use App\Models\Vacancy;
use App\Support\Vacancies\VacancyCompensationInput;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

function feedbackVacancy(array $attributes = []): Vacancy
{
    return Vacancy::factory()->create([
        'company_id' => Company::factory()->create(['status' => CompanyStatus::Active])->id,
        'title' => 'Betrouwbare vergoeding', 'status' => VacancyStatus::Active,
        'is_filled' => false, 'published_at' => now()->subDay(), 'expires_at' => now()->addMonth(), 'deadline_at' => now()->addMonth(),
        'salary_min' => null, 'salary_max' => null, 'salary_currency' => null, 'salary_period' => null, 'salary_basis' => null,
        'rate_min' => null, 'rate_max' => null, 'rate_currency' => null, 'rate_period' => null, ...$attributes,
    ]);
}

test('the reported hourly record is excluded without currency and becomes searchable after explicit Filament correction', function () {
    $vacancy = feedbackVacancy(['title' => 'jos viert feest', 'salary_min' => 44, 'salary_max' => 55, 'salary_period' => CompensationPeriod::Hour, 'salary_basis' => SalaryBasis::GrossOfferedHours]);
    $vacancy->company->update(['name' => 'Schoenen Expert SE']);
    expect(app(VacancyCompensationInput::class)->searchabilityMessage($vacancy))->toContain('Salarisvaluta ontbreekt');
    foreach (['home', 'vacancies.index'] as $route) {
        expect($this->get(route($route, ['vergoeding' => 'uurloon', 'bedrag_van' => 44, 'bedrag_tot' => 100]))->assertOk()->viewData('vacancies')->total())->toBe(0);
    }
    Role::create(['name' => 'admin', 'guard_name' => 'web']);
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    $this->actingAs($admin);
    Livewire::test(EditVacancy::class, ['record' => $vacancy->slug])
        ->fillForm(['salary_currency' => 'EUR'])->call('save')->assertHasNoFormErrors();
    expect($vacancy->fresh()->salary_currency)->toBe('EUR')->and($vacancy->fresh()->salary_basis)->toBe(SalaryBasis::GrossOfferedHours);
    foreach (['home', 'vacancies.index'] as $route) {
        $response = $this->get(route($route, ['vergoeding' => 'uurloon', 'bedrag_van' => 44, 'bedrag_tot' => 100]))->assertOk();
        expect($response->viewData('vacancies')->pluck('id')->all())->toBe([$vacancy->id]);
    }
});

test('compensation overlap is inclusive and kinds remain separate on both pages', function (string $mode, array $fields, int $low, int $high) {
    $vacancy = feedbackVacancy($fields);
    foreach (['home', 'vacancies.index'] as $route) {
        foreach ([[$low, $high + 100, true], [$high, $high, true], [$high + 1, $high + 20, false], ['', $low, true], [$high, '', true], ['', '', true]] as [$minimum, $maximum, $matches]) {
            $response = $this->get(route($route, ['vergoeding' => $mode, 'bedrag_van' => $minimum, 'bedrag_tot' => $maximum]))->assertOk();
            expect($response->viewData('vacancies')->pluck('id')->contains($vacancy->id))->toBe($matches);
        }
        foreach (array_diff(['maand', 'uurloon', 'uurtarief'], [$mode]) as $otherMode) {
            expect($this->get(route($route, ['vergoeding' => $otherMode, 'bedrag_van' => $low]))->assertOk()->viewData('vacancies')->total())->toBe(0);
        }
    }
})->with([
    'month' => ['maand', ['salary_min' => 3100, 'salary_max' => 3500, 'salary_currency' => 'EUR', 'salary_period' => CompensationPeriod::Month, 'salary_basis' => SalaryBasis::GrossFullTimeEquivalent], 3100, 3500],
    'wage' => ['uurloon', ['salary_min' => 44, 'salary_max' => 55, 'salary_currency' => 'EUR', 'salary_period' => CompensationPeriod::Hour], 44, 55],
    'rate' => ['uurtarief', ['rate_min' => 44, 'rate_max' => 55, 'rate_currency' => 'EUR', 'rate_period' => CompensationPeriod::Hour], 44, 55],
]);

test('Filament preserves unrelated legacy edits but requires missing metadata when compensation is changed', function () {
    $vacancy = feedbackVacancy(['salary_min' => 44, 'salary_max' => 55, 'salary_period' => CompensationPeriod::Hour]);
    Role::create(['name' => 'admin', 'guard_name' => 'web']);
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    $this->actingAs($admin);
    Livewire::test(EditVacancy::class, ['record' => $vacancy->slug])
        ->fillForm(['title' => 'Alleen titel aangepast'])->call('save')->assertHasNoFormErrors();
    expect($vacancy->fresh()->salary_currency)->toBeNull();
    Livewire::test(EditVacancy::class, ['record' => $vacancy->slug])
        ->fillForm(['salary_min' => 45])->call('save')->assertHasFormErrors(['salary_currency' => 'required']);
});

test('related cards resolve Company logos themselves and keep separate share and main links', function () {
    $vacancy = feedbackVacancy();
    $vacancy->company->update(['logo' => '/images/smv-logo.svg']);
    $vacancy->load('company.media');
    $html = Blade::render('<x-company.vacancy-card :vacancy="$vacancy" />', compact('vacancy'));
    expect($html)->toContain('/images/smv-logo.svg', 'object-contain p-1', 'data-share-vacancy', 'Deel vacature', 'data-related-vacancy-media');
    $vacancy->company->update(['logo' => null]);
    $vacancy->load('company.media');
    expect(Blade::render('<x-company.vacancy-card :vacancy="$vacancy" />', compact('vacancy')))->not->toContain('<img');
});

test('blog card image and outlined article action have semantic separate links', function () {
    $post = BlogPost::factory()->published()->create(['featured_image' => '/images/about-intro.jpg']);
    $html = Blade::render('<x-blog.card :post="$post" />', compact('post'));
    expect($html)->toContain('aria-label="Lees '.$post->title.'"', 'border border-blue-600', '>Lees artikel</a>');
    $dom = new DOMDocument;
    @$dom->loadHTML($html);
    expect((new DOMXPath($dom))->query('//a//a')->length)->toBe(0);
});

test('advertising and contact reuse only validated configured destinations and preserve contact context', function () {
    config(['smv.contact_links.whatsapp' => 'https://wa.me/31612345678', 'smv.contact_links.calendly' => 'https://calendly.com/smv/gesprek']);
    $this->get(route('advertising'))->assertOk()->assertSee('data-direct-contact', false)->assertSee('https://calendly.com/smv/gesprek')
        ->assertSee('https://wa.me/31612345678')->assertSee('viewBox="0 0 1440 48"', false);
    $this->get(route('contact', ['reason' => 'advertising', 'package' => 'custom']))->assertOk()
        ->assertSee('name="package" type="hidden" value="custom"', false)->assertSee('name="website"', false)
        ->assertSee('Stuur ons een bericht')->assertDontSee('smv_profile.png')->assertSee('smv-logo.svg');
    config(['smv.contact_links.whatsapp' => 'https://evil.invalid/send', 'smv.contact_links.calendly' => 'javascript:alert(1)']);
    $this->get(route('advertising'))->assertOk()->assertDontSee('evil.invalid')->assertDontSee('javascript:alert');
});
