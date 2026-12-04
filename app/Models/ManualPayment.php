<?php

namespace App\Models;

use Database\Factories\ManualPaymentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ManualPayment extends Model
{
    /** @use HasFactory<ManualPaymentFactory> */
    use HasFactory;

    protected $fillable = [
        'order_id',
        'recorded_by_user_id',
        'payment_date',
        'amount_cents',
        'currency',
        'external_reference',
        'internal_note',
    ];

    protected function casts(): array
    {
        return [
            'payment_date' => 'date',
            'amount_cents' => 'integer',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by_user_id');
    }
}
