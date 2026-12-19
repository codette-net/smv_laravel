<?php

use App\Models\BlogPost;
use App\Models\User;
use App\Models\Vacancy;

// Included only after the parent runner verifies its isolated SQLite database.
if (! app()->environment('testing') || config('database.default') !== 'sqlite'
    || realpath(dirname(config('database.connections.sqlite.database'))) !== realpath(storage_path('framework/testing'))) {
    throw new RuntimeException('SMV-127E fixtures require the isolated browser test database.');
}

$feedbackSource = Vacancy::where('slug', 'acceptance-vacancy-manual-internal')->firstOrFail();
foreach (['hourly', 'rate', 'unknown'] as $kind) {
    $vacancy = $feedbackSource->replicate();
    $vacancy->forceFill([
        'slug' => 'browser-smv127e-'.$kind,
        'reference' => 'browser-smv127e-'.$kind,
        'source_reference' => 'browser-smv127e-'.$kind,
        'title' => 'SMV127E '.$kind.' 44-55',
        'salary_min' => $kind === 'rate' ? null : 44,
        'salary_max' => $kind === 'rate' ? null : 55,
        'salary_currency' => $kind === 'hourly' ? 'EUR' : null,
        'salary_period' => $kind === 'rate' ? null : 'hour',
        'salary_basis' => null,
        'rate_min' => $kind === 'rate' ? 44 : null,
        'rate_max' => $kind === 'rate' ? 55 : null,
        'rate_currency' => $kind === 'rate' ? 'EUR' : null,
        'rate_period' => $kind === 'rate' ? 'hour' : null,
        'published_at' => now()->subYears(2),
        'commercial_priority_adjustment' => -100,
        'placement_package' => null,
        'is_featured' => false,
        'promotional_banner_enabled' => false,
    ])->save();
    $vacancy->categories()->sync($feedbackSource->categories()->pluck('categories.id'));
}
BlogPost::where('slug', 'zo-bouw-je-een-moderne-contentstrategie')
    ->update(['featured_image' => '/images/about-intro.jpg']);
$profileUser = User::factory()->create([
    'name' => 'Browser Profiel', 'email' => 'profile-settings@smv-acceptance.test',
    'password' => 'acceptance-demo-password',
]);
$profileUser->assignRole('employer');
