<?php

declare(strict_types=1);

use App\Actions\ManualPlacements\IssueManualInvoice;
use App\Actions\ManualPlacements\ReleaseManualPlacementCredits;
use App\Actions\Orders\CreateOrder;
use App\Enums\AdvertisingPackage;
use App\Enums\CompanyStatus;
use App\Enums\LogoDisplayMode;
use App\Enums\ManualPlacementStatus;
use App\Enums\OrderChannel;
use App\Enums\OrderStatus;
use App\Enums\VacancyStatus;
use App\Models\BlogPost;
use App\Models\Company;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Package;
use App\Models\User;
use App\Models\Vacancy;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require dirname(__DIR__, 3).'/vendor/autoload.php';

$app = require dirname(__DIR__, 3).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$database = (string) config('database.connections.sqlite.database');
$testingDirectory = realpath(dirname(__DIR__, 3).'/storage/framework/testing');
$databaseDirectory = realpath(dirname($database));

if (app()->environment() !== 'testing'
    || $testingDirectory === false
    || $databaseDirectory !== $testingDirectory
    || pathinfo($database, PATHINFO_EXTENSION) !== 'sqlite') {
    fwrite(STDERR, "Refusing to prepare browser fixtures outside the isolated testing database.\n");
    exit(1);
}

$source = Vacancy::query()
    ->where('slug', 'acceptance-vacancy-manual-internal')
    ->firstOrFail();
$editor = User::query()->where('email', 'editor@smv-acceptance.test')->firstOrFail();
$package = Package::query()->where('slug', AdvertisingPackage::Standard->value)->firstOrFail();
$subtotal = $package->price_cents;
$vat = intdiv(($subtotal * $package->vat_rate_basis_points) + 5000, 10000);

$manualPlacementContext = Order::query()->firstOrNew(['order_number' => 'SMV-BROWSER-MANUAL-CONTEXT']);
$manualPlacementContext->forceFill([
    'user_id' => $source->company->user_id,
    'company_id' => $source->company_id,
    'order_number' => 'SMV-BROWSER-MANUAL-CONTEXT',
    'created_by_user_id' => $editor->id,
    'status' => OrderStatus::Draft,
    'channel' => OrderChannel::ManualInvoice,
    'manual_placement_status' => ManualPlacementStatus::Draft,
    'subtotal_cents' => $subtotal,
    'vat_cents' => $vat,
    'vat_rate_basis_points' => $package->vat_rate_basis_points,
    'total_cents' => $subtotal + $vat,
    'currency' => $package->currency,
]);
$manualPlacementContext->save();

$manualPlacementItem = OrderItem::query()->firstOrNew([
    'order_id' => $manualPlacementContext->id,
    'product_code' => $package->slug,
]);
$manualPlacementItem->forceFill([
    'package_id' => $package->id,
    'vacancy_id' => null,
    'title_snapshot' => $package->name,
    'package_type_snapshot' => $package->package_type->value,
    'placement_quantity_snapshot' => $package->placement_quantity,
    'vacancy_duration_days_snapshot' => $package->vacancy_duration_days,
    'commercial_priority_snapshot' => $package->commercial_priority,
    'entitlement_snapshot' => [
        'features' => $package->features ?? [],
        'includes_featured' => $package->includes_featured,
        'includes_social_campaign' => $package->includes_social_campaign,
        'includes_newsletter' => $package->includes_newsletter,
    ],
    'price_cents' => $package->price_cents,
    'currency' => $package->currency,
    'vat_rate_basis_points' => $package->vat_rate_basis_points,
    'quantity' => 1,
    'subtotal_cents' => $subtotal,
    'vat_cents' => $vat,
    'total_cents' => $subtotal + $vat,
]);
$manualPlacementItem->save();

$admin = User::query()->where('email', 'admin@smv-acceptance.test')->firstOrFail();
$releasedManualOrder = Order::query()->firstOrNew(['order_number' => 'SMV-BROWSER-MANUAL-RELEASED']);

if (! $releasedManualOrder->exists) {
    $releasedManualOrder = app(CreateOrder::class)->executeManual(
        $editor,
        $source->company->user,
        $source->company,
        $package,
        1,
        'Prepared browser fixture for editor credit handoff.',
    );
    $releasedManualOrder->update(['order_number' => 'SMV-BROWSER-MANUAL-RELEASED']);
}

if ($releasedManualOrder->placement_credits_released_at === null) {
    if ($releasedManualOrder->manual_placement_status === ManualPlacementStatus::Draft) {
        app(IssueManualInvoice::class)->execute(
            $admin,
            $releasedManualOrder,
            'SMV-BROWSER-MANUAL-INVOICE',
            now(),
            now()->addDays(30),
        );
    }

    app(ReleaseManualPlacementCredits::class)->execute($admin, $releasedManualOrder->fresh());
}

$unentitledPlacement = Vacancy::query()->firstOrNew(['slug' => 'browser-smv-123-unentitled-placement']);
$unentitledPlacement->forceFill($source->replicate()->getAttributes());
$unentitledPlacement->slug = 'browser-smv-123-unentitled-placement';
$unentitledPlacement->reference = 'browser-smv-123-unentitled-placement';
$unentitledPlacement->title = 'Browser SMV-123 plaatsing zonder vrijgegeven recht';
$unentitledPlacement->status = VacancyStatus::Draft;
$unentitledPlacement->published_at = null;
$unentitledPlacement->placement_package = AdvertisingPackage::Standard;
$unentitledPlacement->save();

foreach (range(1, 8) as $number) {
    $key = "browser-smoke-pagination-fixture-{$number}";
    $fixture = Vacancy::query()->firstOrNew(['slug' => $key]);
    $fixture->forceFill($source->replicate()->getAttributes());
    $fixture->slug = $key;
    $fixture->reference = $key;
    $fixture->title = "Browser pagination fixture {$number}";
    // These are ordinary pagination cards, not copies of the source's promotion.
    $fixture->is_featured = false;
    $fixture->commercial_priority_adjustment = 0;
    $fixture->promotional_banner_enabled = false;
    $fixture->promotional_banner_starts_at = null;
    $fixture->promotional_banner_ends_at = null;
    $fixture->promotional_banner_text = null;
    if ($number === 8) {
        // A newer ordinary card for the SMV-125 commercial-versus-date comparison.
        $fixture->published_at = now()->subDay();
    }

    if ($number === 1) {
        $fixture->salary_basis = null;
    }

    if ($number === 2) {
        $fixture->salary_period = null;
        $fixture->salary_basis = null;
    }

    $fixture->save();
    $fixture->categories()->sync($source->categories()->pluck('categories.id'));
}

$blogSource = BlogPost::query()
    ->publiclyVisible()
    ->oldest('published_at')
    ->firstOrFail();

BlogPost::query()
    ->where('slug', 'like', 'browser-blog-pagination-fixture-%')
    ->forceDelete();

$blogAttributes = $blogSource->getAttributes();
unset($blogAttributes['id']);

DB::table('blog_posts')->insert(array_map(function (int $number) use ($blogAttributes): array {
    return [
        ...$blogAttributes,
        'slug' => "browser-blog-pagination-fixture-{$number}",
        'title' => "Browser blog pagination fixture {$number}",
        'published_at' => now()->subYears(2)->addDays($number),
        'created_at' => now(),
        'updated_at' => now(),
    ];
}, range(1, 12)));

require __DIR__.'/prepare-smv124.php';

require __DIR__.'/prepare-smv127e.php';

$mediaCompany = Company::factory()->for($source->company->user)->create([
    'name' => 'SMV Browsermedia',
    'slug' => 'smv-browsermedia',
    'status' => CompanyStatus::Active,
    'logo_display_mode' => LogoDisplayMode::Wide,
    'logo' => null,
    'cover_image' => null,
]);
$mediaCompany->addMedia(resource_path('images/smv-logo.svg'))->preservingOriginal()->toMediaCollection('logo');
$mediaCompany->addMedia(resource_path('images/smv_profile.png'))->preservingOriginal()->toMediaCollection('cover');

$mediaVacancy = Vacancy::factory()->for($mediaCompany)->create([
    'title' => 'SMV Browsermedia accountmanager',
    'slug' => 'smv-browsermedia-accountmanager',
    'status' => VacancyStatus::Active,
    'published_at' => now()->subDays(2),
    'is_filled' => false,
    'is_featured' => false,
]);
$mediaVacancy->addMedia(resource_path('images/smv_profile.png'))
    ->preservingOriginal()->usingFileName('vacaturetest.png')->toMediaCollection(Vacancy::COVER_COLLECTION);

Vacancy::factory()->for($mediaCompany)->create([
    'title' => 'SMV Browsermedia collega',
    'slug' => 'smv-browsermedia-collega',
    'status' => VacancyStatus::Active,
    'published_at' => now()->subDays(2),
    'is_filled' => false,
    'is_featured' => false,
]);
