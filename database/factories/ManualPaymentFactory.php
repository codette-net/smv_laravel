<?php

namespace Database\Factories;

use App\Models\ManualPayment;
use App\Models\Order;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ManualPayment>
 */
class ManualPaymentFactory extends Factory
{
    public function definition(): array
    {
        return [
            'order_id' => Order::factory(),
            'recorded_by_user_id' => User::factory(),
            'payment_date' => now()->toDateString(),
            'amount_cents' => 18900,
            'currency' => 'EUR',
            'external_reference' => 'PAY-'.fake()->unique()->bothify('########??'),
            'internal_note' => null,
        ];
    }
}
