<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('commercial_notification_outbox', function (Blueprint $table): void {
            $table->foreignId('application_id')
                ->nullable()
                ->after('order_operation_id')
                ->constrained('applications')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('commercial_notification_outbox', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('application_id');
        });
    }
};
