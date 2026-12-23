<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('outbound_apply_clicks', function (Blueprint $table): void {
            $table->string('event_type', 20)->default('external_click');
        });
    }

    public function down(): void
    {
        Schema::table('outbound_apply_clicks', function (Blueprint $table): void {
            $table->dropColumn('event_type');
        });
    }
};
