<?php

namespace App\Models;

use App\Enums\ManualPlacementStatus;
use App\Enums\OrderChannel;
use App\Enums\OrderStatus;
use Database\Factories\OrderFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Order extends Model
{
    /** @use HasFactory<OrderFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'user_id',
        'company_id',
        'order_number',
        'status',
        'channel',
        'manual_placement_status',
        'subtotal_cents',
        'vat_cents',
        'total_cents',
        'currency',
        'vat_rate_basis_points',
        'external_invoice_reference',
        'invoice_date',
        'payment_due_date',
        'internal_commercial_note',
        'created_by_user_id',
        'invoice_issued_at',
        'invoice_issued_by_user_id',
        'placement_credits_released_at',
        'placement_credits_released_by',
    ];

    protected function casts(): array
    {
        return [
            'status' => OrderStatus::class,
            'channel' => OrderChannel::class,
            'manual_placement_status' => ManualPlacementStatus::class,
            'subtotal_cents' => 'integer',
            'vat_cents' => 'integer',
            'total_cents' => 'integer',
            'vat_rate_basis_points' => 'integer',
            'invoice_date' => 'date',
            'payment_due_date' => 'date',
            'placement_credits_released_at' => 'datetime',
            'invoice_issued_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function createdByStaff(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function placementCreditsReleasedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'placement_credits_released_by');
    }

    public function invoiceIssuedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invoice_issued_by_user_id');
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function orderItems(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function manualPayments(): HasMany
    {
        return $this->hasMany(ManualPayment::class);
    }

    public function placementCredits(): HasMany
    {
        return $this->hasMany(PlacementCredit::class);
    }

    public function operations(): HasMany
    {
        return $this->hasMany(OrderOperation::class);
    }

    public function commercialNotifications(): HasMany
    {
        return $this->hasMany(CommercialNotification::class);
    }

    public function isManualPlacement(): bool
    {
        return $this->channel === OrderChannel::ManualInvoice;
    }

    public function scopeNeedsManualPlacementAttention(Builder $query): Builder
    {
        return $query
            ->where('channel', OrderChannel::ManualInvoice->value)
            ->where('manual_placement_status', '<>', ManualPlacementStatus::Cancelled->value)
            ->where(function (Builder $query): void {
                $query
                    ->whereNull('placement_credits_released_at')
                    ->orWhere('manual_placement_status', ManualPlacementStatus::InvoiceIssued->value);
            });
    }

    public function needsManualPlacementAttention(): bool
    {
        return $this->isManualPlacement()
            && $this->manual_placement_status !== ManualPlacementStatus::Cancelled
            && ($this->placement_credits_released_at === null
                || $this->manual_placement_status === ManualPlacementStatus::InvoiceIssued);
    }

    public function vacancies(): BelongsToMany
    {
        return $this->belongsToMany(Vacancy::class, 'order_items');
    }

    public static function generateReference(): string
    {
        return 'SMV-'.strtoupper((string) str()->random(12));
    }
}
