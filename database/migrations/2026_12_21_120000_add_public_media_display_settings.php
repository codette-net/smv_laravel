<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table): void {
            $table->string('logo_display_mode', 16)->default('circle');
        });

        Schema::table('vacancies', function (Blueprint $table): void {
            $table->string('card_image_source', 16)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('vacancies', function (Blueprint $table): void {
            $table->dropColumn('card_image_source');
        });

        Schema::table('companies', function (Blueprint $table): void {
            $table->dropColumn('logo_display_mode');
        });
    }
};
