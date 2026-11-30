<?php

namespace App\Models;

use App\Enums\CommercialNotificationStatus;
use App\Enums\CommercialNotificationType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CommercialNotification extends Model
{
    protected $table = 'commercial_notification_outbox';

    protected $fillable = [
        'order_id',
        'payment_id',
        'vacancy_id',
        'order_operation_id',
        'application_id',
        'type',
        'logical_key',
        'recipient_email',
        'status',
        'payload',
        'attempt_count',
        'last_attempt_at',
        'next_attempt_at',
        'sent_at',
        'failure_category',
        'failure_message',
    ];

    protected function casts(): array
    {
        return [
            'type' => CommercialNotificationType::class,
            'status' => CommercialNotificationStatus::class,
            'payload' => 'array',
            'attempt_count' => 'integer',
            'last_attempt_at' => 'datetime',
            'next_attempt_at' => 'datetime',
            'sent_at' => 'datetime',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    public function vacancy(): BelongsTo
    {
        return $this->belongsTo(Vacancy::class);
    }

    public function orderOperation(): BelongsTo
    {
        return $this->belongsTo(OrderOperation::class);
    }

    public function application(): BelongsTo
    {
        return $this->belongsTo(Application::class)->withTrashed();
    }
}
