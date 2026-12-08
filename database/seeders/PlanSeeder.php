<?php

namespace Database\Seeders;

use App\Models\Plan;
use App\Models\PlanEntitlement;
use App\Services\EntitlementService;
use Illuminate\Database\Seeder;

class PlanSeeder extends Seeder
{
    private const array CORE_FEATURES = [
        'pms.reservations', 'pms.front_desk', 'operations.housekeeping',
        'guests.profiles', 'rates.availability', 'finance.folios', 'reports.analytics',
    ];

    /**
     * Launch catalog from spec section 4.2. Prices are illustrative, not
     * approved, in kobo; Enterprise is contract-priced and never auto-invoiced.
     * Plans carry only the core modules; every other capability is an add-on.
     *
     * @var array<string, array{name: string, sort: int, price_minor: int, limits: array<string, int>}>
     */
    private const array CATALOG = [
        'starter' => [
            'name' => 'Starter',
            'sort' => 1,
            'price_minor' => 3_900_000,
            'limits' => ['limits.rooms.max' => 15, 'limits.properties.max' => 1],
        ],
        'growth' => [
            'name' => 'Growth',
            'sort' => 2,
            'price_minor' => 9_900_000,
            'limits' => ['limits.rooms.max' => 50, 'limits.properties.max' => 1],
        ],
        'professional' => [
            'name' => 'Professional',
            'sort' => 3,
            'price_minor' => 19_900_000,
            'limits' => [
                'limits.rooms.max' => 100,
                'limits.properties.max' => 1,
                'limits.api.keys.max' => 5,
                'limits.api.daily_calls' => 10_000,
            ],
        ],
        'enterprise' => [
            'name' => 'Enterprise',
            'sort' => 4,
            'price_minor' => 0,
            'limits' => [
                'limits.rooms.max' => 1000,
                'limits.properties.max' => 50,
                'limits.api.keys.max' => 25,
                'limits.api.daily_calls' => 100_000,
            ],
        ],
    ];

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $marketingByKey = collect(config('marketing.plans', []))->keyBy('key');

        foreach (self::CATALOG as $key => $definition) {
            /** @var array<string, mixed>|null $marketing */
            $marketing = $marketingByKey->get($key);

            $plan = Plan::updateOrCreate(
                ['key' => $key],
                [
                    'name' => $definition['name'],
                    'description' => $marketing['description'] ?? null,
                    'highlights' => $marketing['highlights'] ?? null,
                    'monthly_price_minor' => $definition['price_minor'],
                    'currency' => 'NGN',
                    'sort_order' => $definition['sort'],
                    'is_active' => true,
                    'is_enterprise' => (bool) ($marketing['enterprise'] ?? ($key === 'enterprise')),
                ],
            );

            $kept = [];

            foreach (self::CORE_FEATURES as $feature) {
                $this->grant($plan, $feature, PlanEntitlement::TYPE_BOOLEAN, 'true');
                $kept[] = $feature;
            }

            foreach ($definition['limits'] as $limitKey => $limit) {
                $this->grant($plan, $limitKey, PlanEntitlement::TYPE_INTEGER_LIMIT, (string) $limit);
                $kept[] = $limitKey;
            }

            $plan->entitlements()->whereNotIn('entitlement_key', $kept)->delete();
        }

        app(EntitlementService::class)->flush();
    }

    private function grant(Plan $plan, string $key, string $type, string $value): void
    {
        PlanEntitlement::updateOrCreate(
            ['plan_id' => $plan->id, 'entitlement_key' => $key],
            ['value_type' => $type, 'value' => $value],
        );
    }
}
