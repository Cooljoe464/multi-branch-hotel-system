<?php

namespace Database\Seeders;

use App\Models\Addon;
use App\Models\Branch;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Models\User;
use App\Services\AddonSubscriptionService;
use App\Services\BillingService;
use App\Services\SubscriptionService;
use Illuminate\Database\Seeder;

/**
 * Demo billing data for the platform-owner console. Gives the seeded
 * hotels a live branch subscription each (varied plans and billing
 * cycles), add-ons per branch and a current-month invoice per monthly
 * branch, so the tenants, subscriptions, catalog preview and statement
 * pages all render with data.
 *
 * Depends on PlanSeeder (published plan versions and prices),
 * AddonSeeder (published add-on prices) and AdminSeeder (the hotels).
 * Safe to re-run: every write is idempotent.
 */
class PlatformDemoSeeder extends Seeder
{
    /**
     * @var array<string, array{plan: string, cycle: string, addons: list<string>}>
     */
    private const BRANCH_DEMO = [
        'EGH-001' => ['plan' => 'growth', 'cycle' => 'monthly', 'addons' => ['channels', 'pos']],
        'EGH-002' => ['plan' => 'professional', 'cycle' => 'annual', 'addons' => ['channels', 'wifi']],
        'CBR-002' => ['plan' => 'starter', 'cycle' => 'monthly', 'addons' => ['promotions']],
    ];

    public function run(): void
    {
        $actorId = User::query()->where('email', 'platform.owner@hotel.com')->value('id');

        Tenant::query()->where('slug', 'eko-grand-hotel')->whereNull('billing_email')
            ->update(['billing_email' => 'billing@ekograndhotel.com']);
        Tenant::query()->where('slug', 'calabar-beach-resort-spa')->whereNull('billing_email')
            ->update(['billing_email' => 'reservations@calabarbeachresort.com']);

        $this->ensureEkoAnnexBranch();

        foreach (self::BRANCH_DEMO as $code => $demo) {
            $branch = Branch::query()->where('code', $code)->first();

            if ($branch === null) {
                continue;
            }

            $subscription = app(SubscriptionService::class)
                ->startTrialForBranch($branch, $demo['plan'], (int) config('billing.trial_days'));

            if ($subscription === null) {
                continue;
            }

            $this->activate($subscription, $demo['cycle']);

            foreach ($demo['addons'] as $addonKey) {
                $addon = Addon::query()->where('key', $addonKey)->where('is_active', true)->first();

                if ($addon !== null) {
                    app(AddonSubscriptionService::class)->attach($branch, $addon, $actorId, 'Demo add-on');
                }
            }

            // Annual subscriptions invoice once a year; the monthly demo
            // invoice covers the current period. generateInvoice is
            // idempotent per subscription and month.
            if ($demo['cycle'] === 'monthly') {
                app(BillingService::class)->generateInvoice($subscription->fresh() ?? $subscription, now());
            }
        }
    }

    private function activate(Subscription $subscription, string $cycle): void
    {
        $subscription->update([
            'status' => Subscription::STATUS_ACTIVE,
            'billing_cycle' => $cycle,
            'trial_ends_at' => null,
            'current_period_ends_at' => $cycle === 'annual'
                ? now()->addYear()->endOfMonth()
                : now()->endOfMonth(),
        ]);
    }

    private function ensureEkoAnnexBranch(): void
    {
        $tenant = Tenant::query()->where('slug', 'eko-grand-hotel')->first();

        if ($tenant === null) {
            return;
        }

        Branch::firstOrCreate(
            ['code' => 'EGH-002'],
            [
                'tenant_id' => $tenant->id,
                'name' => 'Eko Grand Hotel — Annex',
                'slug' => 'eko-grand-hotel-annex',
                'address' => '44 Marina Road, Lagos Island',
                'city' => 'Lagos',
                'state' => 'Lagos',
                'country' => 'NG',
                'postal_code' => '102273',
                'phone' => '+234-1-271-0201',
                'email' => 'annex@ekograndhotel.com',
                'timezone' => 'Africa/Lagos',
                'currency_code' => 'NGN',
                'currency_symbol' => '₦',
                'tax_rate' => 7.5,
                'tax_label' => 'VAT',
                'is_active' => true,
                'is_primary' => false,
            ],
        );
    }
}
