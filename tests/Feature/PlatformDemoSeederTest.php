<?php

use App\Models\BillingInvoice;
use App\Models\Branch;
use App\Models\Subscription;
use App\Models\SubscriptionItem;
use App\Models\Tenant;
use Database\Seeders\AddonSeeder;
use Database\Seeders\AdminSeeder;
use Database\Seeders\PlanSeeder;
use Database\Seeders\PlatformDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(RefreshDatabase::class);

function seedPlatformDemo(TestCase $test): void
{
    $test->seed(PlanSeeder::class);
    $test->seed(AddonSeeder::class);
    $test->seed(AdminSeeder::class);
    $test->seed(PlatformDemoSeeder::class);
}

test('platform demo seeder gives every hotel branch a priced subscription, add-ons and invoices', function () {
    seedPlatformDemo($this);

    $eko = Tenant::query()->where('slug', 'eko-grand-hotel')->firstOrFail();

    expect($eko->branches()->count())->toBe(2);

    /** @var array<string, Branch> $byCode */
    $byCode = Branch::query()->whereIn('code', ['EGH-001', 'EGH-002', 'CBR-002'])->get()->keyBy('code');

    foreach ($byCode as $branch) {
        $subscription = $branch->subscription;

        expect($subscription)->not->toBeNull()
            ->and($subscription->status)->toBe(Subscription::STATUS_ACTIVE)
            ->and($subscription->plan_version_id)->not->toBeNull()
            ->and($subscription->plan_price_id)->not->toBeNull()
            ->and((int) $subscription->planPrice->amount_minor)->toBeGreaterThan(0);
    }

    expect($byCode['EGH-001']->subscription->billing_cycle)->toBe('monthly')
        ->and($byCode['EGH-002']->subscription->billing_cycle)->toBe('annual')
        ->and($byCode['CBR-002']->subscription->billing_cycle)->toBe('monthly');

    $pricedAddonItems = fn (Branch $branch): int => SubscriptionItem::query()
        ->where('item_type', 'addon')
        ->where('subscription_id', $branch->subscription->id)
        ->whereNotNull('addon_id')
        ->where('price_minor', '>', 0)
        ->count();

    expect($pricedAddonItems($byCode['EGH-001']))->toBe(2)
        ->and($pricedAddonItems($byCode['EGH-002']))->toBe(2)
        ->and($pricedAddonItems($byCode['CBR-002']))->toBe(1);

    // Every branch is invoiced for its current period: one month for the
    // monthly branches, twelve months for the annual branch.
    expect(BillingInvoice::query()->where('branch_id', $byCode['EGH-001']->id)->count())->toBe(1)
        ->and(BillingInvoice::query()->where('branch_id', $byCode['CBR-002']->id)->count())->toBe(1)
        ->and(BillingInvoice::query()->where('branch_id', $byCode['EGH-002']->id)->count())->toBe(1)
        ->and((int) BillingInvoice::query()->where('branch_id', $byCode['EGH-001']->id)->value('total_minor'))->toBeGreaterThan(0);

    $annualInvoice = BillingInvoice::query()->where('branch_id', $byCode['EGH-002']->id)->firstOrFail();

    expect($annualInvoice->period_start->diffInMonths($annualInvoice->period_end))->toBeGreaterThanOrEqual(11)
        ->and((int) $annualInvoice->total_minor)->toBeGreaterThan((int) BillingInvoice::query()->where('branch_id', $byCode['EGH-001']->id)->value('total_minor'));
});

test('platform demo seeder is idempotent', function () {
    seedPlatformDemo($this);

    $snapshot = fn (): array => [
        'branches' => Branch::query()->count(),
        'subscriptions' => Subscription::query()->count(),
        'invoices' => BillingInvoice::query()->count(),
        'addon_items' => SubscriptionItem::query()->where('item_type', 'addon')->count(),
    ];

    $before = $snapshot();

    $this->seed(PlatformDemoSeeder::class);

    expect($snapshot())->toBe($before);
});
