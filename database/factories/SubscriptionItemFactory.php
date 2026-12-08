<?php

namespace Database\Factories;

use App\Models\Subscription;
use App\Models\SubscriptionItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SubscriptionItem>
 */
class SubscriptionItemFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'subscription_id' => Subscription::factory(),
            'item_type' => 'plan',
            'entitlement_key' => null,
            'value_type' => null,
            'value' => null,
            'quantity' => 1,
            'price_minor' => 0,
            'currency' => 'NGN',
            'status' => 'active',
            'effective_from' => now()->toDateString(),
            'effective_until' => null,
        ];
    }

    public function plan(int $priceMinor = 0): static
    {
        return $this->state(fn (): array => [
            'item_type' => 'plan',
            'price_minor' => $priceMinor,
        ]);
    }

    public function addon(string $entitlementKey, int $priceMinor = 0): static
    {
        return $this->state(fn (): array => [
            'item_type' => 'addon',
            'entitlement_key' => $entitlementKey,
            'value_type' => 'boolean',
            'value' => 'true',
            'price_minor' => $priceMinor,
        ]);
    }

    public function granted(string $entitlementKey, string $valueType = 'boolean', string|int $value = 'true'): static
    {
        return $this->state(fn (): array => [
            'item_type' => 'granted',
            'entitlement_key' => $entitlementKey,
            'value_type' => $valueType,
            'value' => (string) $value,
        ]);
    }

    public function forSubscription(Subscription $subscription): static
    {
        return $this->state(fn (): array => [
            'subscription_id' => $subscription->id,
        ]);
    }
}
