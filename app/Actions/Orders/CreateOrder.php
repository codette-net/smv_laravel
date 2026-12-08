<?php

namespace App\Actions\Orders;

use App\Actions\CommercialMail\RecordCommercialNotification;
use App\Enums\AdvertisingPackage;
use App\Enums\ManualPlacementStatus;
use App\Enums\OrderChannel;
use App\Enums\OrderStatus;
use App\Enums\PackageType;
use App\Models\Company;
use App\Models\Order;
use App\Models\Package;
use App\Models\User;
use App\Models\Vacancy;
use App\Support\Commerce\PackageCatalogue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

class CreateOrder
{
    public function __construct(
        private readonly PackageCatalogue $catalogue,
        private readonly RecordCommercialNotification $recordNotification,
    ) {}

    /**
     * Create an auditable order from the currently offered products.
     *
     * Each item accepts a Package, an AdvertisingPackage, or its stable slug/value,
     * plus an optional Company-owned Vacancy and quantity. VAT defaults to the
     * selected package configuration and may be explicitly overridden for a supported
     * tax treatment.
     *
     * @param  array<int, array{package: Package|AdvertisingPackage|string, vacancy?: Vacancy|null, quantity?: int, vat_rate_basis_points?: int|null}>  $items
     */
    public function execute(
        User $purchaser,
        Company $company,
        array $items,
        ?OrderStatus $status = null,
    ): Order {
        if ($company->user_id !== $purchaser->id) {
            throw new InvalidArgumentException('The purchaser must own the selected company.');
        }

        if ($items === []) {
            throw new InvalidArgumentException('An order must contain at least one item.');
        }

        return $this->create(
            $purchaser,
            $company,
            $items,
            $status,
            channel: OrderChannel::Stripe,
            createdByStaffId: null,
            internalCommercialNote: null,
            allowManualPackage: false,
            recordNotification: true,
        );
    }

    public function executeManual(
        User $actor,
        User $purchaser,
        Company $company,
        Package $package,
        int $quantity = 1,
        ?string $internalCommercialNote = null,
    ): Order {
        if (! $actor->can('manual_placements.create')) {
            throw new InvalidArgumentException('U mag geen handmatige plaatsingen aanmaken.');
        }

        if ($company->user_id !== $purchaser->id) {
            throw new InvalidArgumentException('De geselecteerde werkgever moet eigenaar zijn van het bedrijf.');
        }

        if ($quantity < 1 || $quantity > 100) {
            throw new InvalidArgumentException('Het aantal plaatsingen moet tussen 1 en 100 liggen.');
        }

        return $this->create(
            $purchaser,
            $company,
            [['package' => $package, 'quantity' => $quantity]],
            OrderStatus::Draft,
            channel: OrderChannel::ManualInvoice,
            createdByStaffId: $actor->id,
            internalCommercialNote: $internalCommercialNote,
            allowManualPackage: true,
            recordNotification: false,
        );
    }

    /** @param array<int, array{package: Package|AdvertisingPackage|string, vacancy?: Vacancy|null, quantity?: int, vat_rate_basis_points?: int|null}> $items */
    private function create(
        User $purchaser,
        Company $company,
        array $items,
        ?OrderStatus $status,
        OrderChannel $channel,
        ?int $createdByStaffId,
        ?string $internalCommercialNote,
        bool $allowManualPackage,
        bool $recordNotification,
    ): Order {
        return DB::transaction(function () use ($purchaser, $company, $items, $status, $channel, $createdByStaffId, $internalCommercialNote, $allowManualPackage, $recordNotification): Order {
            $snapshots = collect($items)->map(fn (array $item): array => $this->snapshotItem($item, $company, $allowManualPackage))->values();

            $currency = $snapshots->pluck('currency')->unique()->sole();
            $subtotal = $snapshots->sum('subtotal_cents');
            $vat = $snapshots->sum('vat_cents');
            $vatRates = $snapshots->pluck('vat_rate_basis_points')->filter(fn ($rate): bool => $rate !== null)->unique();

            $order = Order::create([
                'user_id' => $purchaser->id,
                'company_id' => $company->id,
                'order_number' => $this->uniqueOrderNumber(),
                'status' => $status ?? OrderStatus::Draft,
                'channel' => $channel,
                'manual_placement_status' => $channel === OrderChannel::ManualInvoice ? ManualPlacementStatus::Draft : null,
                'subtotal_cents' => $subtotal,
                'vat_cents' => $vat,
                'total_cents' => $subtotal + $vat,
                'currency' => $currency,
                'vat_rate_basis_points' => $vatRates->count() === 1 ? $vatRates->sole() : null,
                'created_by_user_id' => $createdByStaffId,
                'internal_commercial_note' => $internalCommercialNote,
            ]);

            foreach ($snapshots as $snapshot) {
                $order->orderItems()->create([
                    'package_id' => $snapshot['package_id'],
                    'vacancy_id' => $snapshot['vacancy_id'],
                    'product_code' => $snapshot['product_code'],
                    'title_snapshot' => $snapshot['title_snapshot'],
                    'package_type_snapshot' => $snapshot['package_type_snapshot'],
                    'placement_quantity_snapshot' => $snapshot['placement_quantity_snapshot'],
                    'vacancy_duration_days_snapshot' => $snapshot['vacancy_duration_days_snapshot'],
                    'commercial_priority_snapshot' => $snapshot['commercial_priority_snapshot'],
                    'entitlement_snapshot' => $snapshot['entitlement_snapshot'],
                    'price_cents' => $snapshot['price_cents'],
                    'currency' => $snapshot['currency'],
                    'vat_rate_basis_points' => $snapshot['vat_rate_basis_points'],
                    'quantity' => $snapshot['quantity'],
                    'subtotal_cents' => $snapshot['subtotal_cents'],
                    'vat_cents' => $snapshot['vat_cents'],
                    'total_cents' => $snapshot['subtotal_cents'] + $snapshot['vat_cents'],
                ]);
            }

            $order->load(['orderItems.package', 'orderItems.vacancy', 'company', 'user', 'placementCredits']);
            if ($channel === OrderChannel::ManualInvoice) {
                $this->recordNotification->manualOrderCreated($order);
            }
            if ($recordNotification) {
                $this->recordNotification->orderCreated($order);
            }

            return $order;
        });
    }

    /** @param array{package: Package|AdvertisingPackage|string, vacancy?: Vacancy|null, quantity?: int, vat_rate_basis_points?: int|null} $item */
    private function snapshotItem(array $item, Company $company, bool $allowManualPackage = false): array
    {
        $product = $this->resolveProduct($item['package'] ?? null, $allowManualPackage);
        $quantity = (int) ($item['quantity'] ?? 1);
        $vatRate = array_key_exists('vat_rate_basis_points', $item)
            ? $item['vat_rate_basis_points']
            : $product['vat_rate_basis_points'];

        if ($quantity < 1) {
            throw new InvalidArgumentException('Order item quantity must be at least one.');
        }

        if ($vatRate !== null && $vatRate < 0) {
            throw new InvalidArgumentException('VAT rate cannot be negative.');
        }

        $vacancy = $item['vacancy'] ?? null;
        if ($vacancy !== null && $vacancy->company_id !== $company->id) {
            throw new InvalidArgumentException('The vacancy must belong to the selected company.');
        }

        $subtotal = $product['price_cents'] * $quantity;
        $vat = $vatRate === null ? 0 : intdiv(($subtotal * $vatRate) + 5000, 10000);

        return [
            'package_id' => $product['package_id'],
            'vacancy_id' => $vacancy?->id,
            'product_code' => $product['product_code'],
            'title_snapshot' => $product['title_snapshot'],
            'package_type_snapshot' => $product['package_type_snapshot'],
            'placement_quantity_snapshot' => $product['placement_quantity_snapshot'],
            'vacancy_duration_days_snapshot' => $product['vacancy_duration_days_snapshot'],
            'commercial_priority_snapshot' => $product['commercial_priority_snapshot'],
            'entitlement_snapshot' => $product['entitlement_snapshot'],
            'price_cents' => $product['price_cents'],
            'currency' => $product['currency'],
            'vat_rate_basis_points' => $vatRate,
            'quantity' => $quantity,
            'subtotal_cents' => $subtotal,
            'vat_cents' => $vat,
        ];
    }

    /** @return array{package_id: int|null, product_code: string, title_snapshot: string, package_type_snapshot: string, placement_quantity_snapshot: int, vacancy_duration_days_snapshot: int, commercial_priority_snapshot: int, entitlement_snapshot: array<string, mixed>, price_cents: int, currency: string, vat_rate_basis_points: int|null} */
    private function resolveProduct(Package|AdvertisingPackage|string|null $product, bool $allowManualPackage = false): array
    {
        if ($product instanceof Package) {
            if ($allowManualPackage) {
                if (! $product->hasApprovedPrice()
                    || $product->price_cents < 1
                    || $product->package_type !== PackageType::Placement
                    || AdvertisingPackage::tryFrom($product->slug) === null
                    || $product->placement_quantity < 1
                    || $product->vacancy_duration_days === null
                    || $product->vacancy_duration_days < 1
                    || $product->vat_rate_basis_points === null) {
                    throw new InvalidArgumentException('Het geselecteerde pakket heeft geen goedgekeurde handmatige plaatsingsvoorwaarden.');
                }
            } elseif (! $product->isAvailableForCheckout()) {
                throw new InvalidArgumentException('The selected package is not available for purchase.');
            }

            return [
                'package_id' => $product->exists ? $product->id : null,
                'product_code' => $product->slug,
                'title_snapshot' => $product->name,
                'package_type_snapshot' => $product->package_type->value,
                'placement_quantity_snapshot' => $product->placement_quantity,
                'vacancy_duration_days_snapshot' => (int) $product->vacancy_duration_days,
                'commercial_priority_snapshot' => $product->commercial_priority,
                'entitlement_snapshot' => [
                    'features' => $product->features ?? [],
                    'includes_featured' => $product->includes_featured,
                    'includes_social_campaign' => $product->includes_social_campaign,
                    'includes_newsletter' => $product->includes_newsletter,
                ],
                'price_cents' => $product->price_cents,
                'currency' => strtoupper($product->currency),
                'vat_rate_basis_points' => $product->vat_rate_basis_points,
            ];
        }

        $package = $product instanceof AdvertisingPackage
            ? $product
            : AdvertisingPackage::tryFrom((string) $product);

        $catalogPackage = $package !== null
            ? $this->catalogue->find($package)
            : (is_string($product) ? $this->catalogue->find($product) : null);

        if ($catalogPackage === null) {
            throw new InvalidArgumentException('The selected package is not available for purchase.');
        }

        return $this->resolveProduct($catalogPackage, $allowManualPackage);
    }

    private function uniqueOrderNumber(): string
    {
        do {
            $number = 'SMV-'.Str::upper(Str::random(12));
        } while (Order::withTrashed()->where('order_number', $number)->exists());

        return $number;
    }
}
