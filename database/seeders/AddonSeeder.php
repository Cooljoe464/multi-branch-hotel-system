<?php

namespace Database\Seeders;

use App\Models\Addon;
use App\Models\AddonPrice;
use App\Models\Feature;
use App\Models\Module;
use App\Support\FeatureManifest;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Artisan;

/**
 * Seeds the paid add-ons that sit outside the base plan. Prices are launch
 * placeholders in kobo and can be changed from the platform catalog; annual
 * prices are twelve monthly payments less the configured discount.
 */
class AddonSeeder extends Seeder
{
    /**
     * @var array<string, array{name: string, module: string, monthly_minor: int, features: list<string>, description: string}>
     */
    private const array ADDONS = [
        'einvoice' => [
            'name' => 'E-Invoice (NRS)',
            'module' => 'einvoice',
            'monthly_minor' => 1_000_000,
            'features' => ['einvoice.mbs'],
            'description' => 'NRS e-invoicing through the accredited partner.',
        ],
        'whatsapp_concierge' => [
            'name' => 'WhatsApp Concierge',
            'module' => 'channels',
            'monthly_minor' => 2_500_000,
            'features' => ['channels.concierge'],
            'description' => 'Two-way WhatsApp messaging for guests and concierge.',
        ],
        'finance_extras' => [
            'name' => 'Finance Extras',
            'module' => 'finance',
            'monthly_minor' => 1_500_000,
            'features' => ['finance.accounting_export', 'finance.corporate_credit'],
            'description' => 'Accounting exports, connectors and the corporate credit ledger.',
        ],
        'locks' => [
            'name' => 'Smart Locks',
            'module' => 'locks',
            'monthly_minor' => 2_000_000,
            'features' => [
                'locks.issue',
                'locks.provider.assa_abloy',
                'locks.provider.salto',
                'locks.provider.duowin',
                'locks.provider.dormakaba',
                'locks.provider.ttlock',
                'locks.provider.fias',
                'locks.provider.lock_sdk',
                'locks.provider.btlock',
            ],
            'description' => 'Mobile key issuance and certified lock providers.',
        ],
        'pos' => [
            'name' => 'Point of Sale',
            'module' => 'pos',
            'monthly_minor' => 2_500_000,
            'features' => ['pos.sales'],
            'description' => 'POS terminals and room charges.',
        ],
        'wifi' => [
            'name' => 'Wi-Fi Management',
            'module' => 'wifi',
            'monthly_minor' => 1_500_000,
            'features' => ['wifi.vouchers', 'wifi.tier_upsell'],
            'description' => 'Guest Wi-Fi vouchers and tier upsell.',
        ],
        'channels' => [
            'name' => 'Channel Manager',
            'module' => 'channels',
            'monthly_minor' => 3_500_000,
            'features' => ['channels.sync'],
            'description' => 'Two-way OTA rate and availability sync.',
        ],
        'events' => [
            'name' => 'Events & Groups',
            'module' => 'events',
            'monthly_minor' => 1_500_000,
            'features' => ['events.bookings'],
            'description' => 'Room blocks, rooming lists and events.',
        ],
        'group_booking' => [
            'name' => 'Group Booking',
            'module' => 'pms',
            'monthly_minor' => 1_500_000,
            'features' => ['pms.group_booking'],
            'description' => 'Group reservations and rooming lists.',
        ],
        'promotions' => [
            'name' => 'Promotions & Rates',
            'module' => 'rates',
            'monthly_minor' => 1_000_000,
            'features' => ['rates.promotions'],
            'description' => 'Seasonal rates, packages and promotions.',
        ],
        'public_api' => [
            'name' => 'Public API',
            'module' => 'api',
            'monthly_minor' => 2_000_000,
            'features' => ['api.public'],
            'description' => 'Developer API access for integrations.',
        ],
    ];

    public function run(): void
    {
        if (Module::query()->count() === 0) {
            Artisan::call('features:sync');
        }

        $discount = config()->integer('billing.annual_discount_basis_points', 1500);
        $featuresByKey = Feature::query()->get()->keyBy('key');
        $modulesByKey = Module::query()->get()->keyBy('key');
        $manifest = collect(FeatureManifest::entries())->keyBy('key');

        $sort = 0;

        foreach (self::ADDONS as $key => $definition) {
            $sort += 10;
            $module = $modulesByKey->get($definition['module']);

            if ($module === null) {
                continue;
            }

            $addon = Addon::query()->updateOrCreate(
                ['key' => $key],
                [
                    'name' => $definition['name'],
                    'description' => $definition['description'],
                    'module_id' => $module->id,
                    'sort_order' => $sort,
                    'is_active' => true,
                ],
            );

            $addon->features()->delete();

            foreach ($definition['features'] as $featureKey) {
                $feature = $featuresByKey->get($featureKey);

                if ($feature === null) {
                    continue;
                }

                $addon->features()->create([
                    'entitlement_key' => $feature->key,
                    'value_type' => $feature->feature_type === Feature::TYPE_LIMIT ? 'integer_limit' : 'boolean',
                    'value' => $feature->feature_type === Feature::TYPE_LIMIT ? '0' : 'true',
                ]);
            }

            $this->seedPrice($addon, 'monthly', $definition['monthly_minor'], now()->startOfMonth()->toDateString());
            $annual = (int) round($definition['monthly_minor'] * 12 * (1 - $discount / 10_000));
            $this->seedPrice($addon, 'annual', $annual, now()->startOfMonth()->toDateString());
        }

        // Keep every priced feature priceable now that e-invoicing is optional.
        foreach ($manifest as $entry) {
            $feature = $featuresByKey->get($entry['key']);

            if ($feature !== null && in_array($feature->key, array_merge(...array_column(self::ADDONS, 'features')), true)) {
                $feature->update(['is_priceable' => true]);
            }
        }
    }

    private function seedPrice(Addon $addon, string $interval, int $amountMinor, string $effectiveFrom): void
    {
        $existing = AddonPrice::query()
            ->where('addon_id', $addon->id)
            ->where('interval', $interval)
            ->where('status', 'published')
            ->whereDate('effective_from', $effectiveFrom)
            ->first();

        if ($existing !== null) {
            if ((int) $existing->amount_minor !== $amountMinor) {
                $existing->update(['amount_minor' => $amountMinor, 'currency' => 'NGN']);
            }

            return;
        }

        AddonPrice::create([
            'addon_id' => $addon->id,
            'amount_minor' => $amountMinor,
            'currency' => 'NGN',
            'interval' => $interval,
            'effective_from' => $effectiveFrom,
            'status' => 'published',
        ]);
    }
}
