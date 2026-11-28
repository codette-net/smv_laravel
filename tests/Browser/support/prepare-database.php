<?php

declare(strict_types=1);

use App\Models\BlogPost;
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

foreach (range(1, 8) as $number) {
    $key = "browser-smoke-pagination-fixture-{$number}";
    $fixture = Vacancy::query()->firstOrNew(['slug' => $key]);
    $fixture->forceFill($source->replicate()->getAttributes());
    $fixture->slug = $key;
    $fixture->reference = $key;
    $fixture->title = "Browser pagination fixture {$number}";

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
