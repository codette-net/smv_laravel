<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->string('channel')->default('stripe')->after('status');
            $table->string('manual_placement_status')->nullable()->after('channel');
            $table->string('external_invoice_reference')->nullable()->unique();
            $table->date('invoice_date')->nullable();
            $table->date('payment_due_date')->nullable();
            $table->text('internal_commercial_note')->nullable();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('invoice_issued_at')->nullable();
            $table->foreignId('invoice_issued_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('placement_credits_released_at')->nullable();
            $table->foreignId('placement_credits_released_by')->nullable()->constrained('users')->nullOnDelete();

            $table->index(['channel', 'manual_placement_status'], 'orders_manual_channel_status_index');
        });

        Schema::create('manual_payments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_id')->constrained()->restrictOnDelete();
            $table->foreignId('recorded_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->date('payment_date');
            $table->unsignedInteger('amount_cents');
            $table->string('currency', 3);
            $table->string('external_reference')->unique();
            $table->text('internal_note')->nullable();
            $table->timestamps();

            $table->unique('order_id');
            $table->index(['order_id', 'payment_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('manual_payments');

        Schema::table('orders', function (Blueprint $table): void {
            $table->dropIndex('orders_manual_channel_status_index');
            $table->dropForeign(['created_by_user_id']);
            $table->dropForeign(['invoice_issued_by_user_id']);
            $table->dropForeign(['placement_credits_released_by']);
            $table->dropColumn([
                'channel',
                'manual_placement_status',
                'external_invoice_reference',
                'invoice_date',
                'payment_due_date',
                'internal_commercial_note',
                'created_by_user_id',
                'invoice_issued_at',
                'invoice_issued_by_user_id',
                'placement_credits_released_at',
                'placement_credits_released_by',
            ]);
        });
    }
};
