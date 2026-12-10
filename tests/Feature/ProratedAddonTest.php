<?php

use App\Models\Addon;
use App\Models\AddonFeature;
use App\Models\AddonPrice;
use App\Models\BillingInvoice;
use App\Models\Branch;
use App\Models\Module;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\SubscriptionItem;
use App\Models\Tenant;
use App\Services\AddonSubscriptionService;
use App\Services\EntitlementService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * @return array{branch: Branch, addon: Addon, service: AddonSubscriptionService}
 */
function proratedAddonSetup(): array
{
    $tenant = Tenant::factory()->create();
    $branch = Branch::factory()->for($tenant)->create();
    $plan = Plan::factory()->create(['key' => 'growth', 'name' => 'Growth', 'monthly_price_minor' => 5_000_000, 'currency' => 'NGN']);

    $subscription = Subscription::factory()
        ->for($tenant)
        ->for($plan)
        ->create(['branch_id' => $branch->id, 'status' => Subscription::STATUS_ACTIVE]);

    $module = Module::create(['key' => 'locks', 'name' => 'Locks', 'billing_kind' => 'addon', 'is_active' => true]);
    $addon = Addon::create(['key' => 'locks', 'name' => 'Smart Locks', 'module_id' => $module->id, 'is_active' => true]);
    AddonFeature::create(['addon_id' => $addon->id, 'entitlement_key' => 'locks.issue', 'value_type' => 'boolean', 'value' => 'true']);
    AddonPrice::create([
        'addon_id' => $addon->id,
        'amount_minor' => 1_000_000,
        'currency' => 'NGN',
        'interval' => 'monthly',
        'status' => 'published',
        'effective_from' => now()->toDateString(),
    ]);

    return ['branch' => $branch, 'addon' => $addon, 'service' => app(AddonSubscriptionService::class)];
}

test('purchasing an add-on mid-period attaches the feature, issues a prorated invoice and unlocks the entitlement', function () {
    ['branch' => $branch, 'addon' => $addon, 'service' => $service] = proratedAddonSetup($this);

    $result = $service->purchase($branch, $addon, null, 'Tenant self-service purchase');

    expect($result['quote'])->not->toBeNull()
        ->and($result['quote']['amount_minor'])->toBeGreaterThan(0)
        ->and($result['quote']['days'])->toBeGreaterThan(0)
        ->and($result['invoice'])->not->toBeNull()
        ->and($result['invoice']->number)->toContain('ADDON-'.$addon->id)
        ->and($result['invoice']->total_minor)->toBe($result['quote']['total_minor']);

    // The feature item and the priced item are on the subscription.
    $items = SubscriptionItem::query()
        ->where('subscription_id', $result['subscription']->id)
        ->get();

    expect($items->where('item_type', 'addon')->where('addon_id', $addon->id)->count())->toBe(2)
        ->and($items->contains(fn (SubscriptionItem $item) => $item->entitlement_key === 'locks.issue'))->toBeTrue();

    // The entitlement unlocks immediately.
    expect(app(EntitlementService::class)->allowsForBranch($branch, 'locks.issue'))->toBeTrue();

    // The period invoice plus the prorated supplemental invoice exist.
    expect(BillingInvoice::query()->count())->toBe(2);
});
