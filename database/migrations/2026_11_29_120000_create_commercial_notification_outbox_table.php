<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('commercial_notification_outbox', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_id')->constrained()->restrictOnDelete();
            $table->foreignId('payment_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('type');
            $table->string('logical_key')->unique();
            $table->string('recipient_email');
            $table->string('status');
            $table->json('payload');
            $table->unsignedSmallInteger('attempt_count')->default(0);
            $table->timestamp('last_attempt_at')->nullable();
            $table->timestamp('next_attempt_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->string('failure_category')->nullable();
            $table->string('failure_message')->nullable();
            $table->timestamps();

            $table->unique(['order_id', 'type'], 'commercial_notification_order_type_unique');
            $table->index(['status', 'next_attempt_at'], 'commercial_notification_delivery_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('commercial_notification_outbox');
    }
};
