<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('commercial_notification_outbox', function (Blueprint $table): void {
            $table->foreignId('order_id')->nullable()->change();
            $table->foreignId('vacancy_id')
                ->nullable()
                ->after('payment_id')
                ->constrained()
                ->restrictOnDelete();
            $table->foreignId('order_operation_id')
                ->nullable()
                ->after('vacancy_id')
                ->constrained('order_operations')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('commercial_notification_outbox', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('order_operation_id');
            $table->dropConstrainedForeignId('vacancy_id');
            $table->foreignId('order_id')->nullable(false)->change();
        });
    }
};
