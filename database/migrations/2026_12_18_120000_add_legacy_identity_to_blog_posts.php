<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('blog_posts', function (Blueprint $table): void {
            $table->string('legacy_wp_id')->nullable()->unique();
            $table->json('legacy_import_metadata')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('blog_posts', function (Blueprint $table): void {
            $table->dropUnique(['legacy_wp_id']);
            $table->dropColumn(['legacy_wp_id', 'legacy_import_metadata']);
        });
    }
};
