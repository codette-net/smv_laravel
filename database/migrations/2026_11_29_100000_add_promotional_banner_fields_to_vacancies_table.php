<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vacancies', function (Blueprint $table): void {
            $table->boolean('promotional_banner_enabled')->default(false)->after('is_featured');
            $table->dateTime('promotional_banner_starts_at')->nullable()->after('promotional_banner_enabled');
            $table->dateTime('promotional_banner_ends_at')->nullable()->after('promotional_banner_starts_at');
            $table->string('promotional_banner_text', 255)->nullable()->after('promotional_banner_ends_at');
            $table->index(['promotional_banner_enabled', 'promotional_banner_starts_at'], 'vacancies_promotional_banner_start_index');
            $table->index(['promotional_banner_enabled', 'promotional_banner_ends_at'], 'vacancies_promotional_banner_end_index');
        });
    }

    public function down(): void
    {
        Schema::table('vacancies', function (Blueprint $table): void {
            $table->dropIndex('vacancies_promotional_banner_start_index');
            $table->dropIndex('vacancies_promotional_banner_end_index');
            $table->dropColumn([
                'promotional_banner_enabled',
                'promotional_banner_starts_at',
                'promotional_banner_ends_at',
                'promotional_banner_text',
            ]);
        });
    }
};
