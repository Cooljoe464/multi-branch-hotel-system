<?php

use App\Models\Plan;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Models\User;
use App\Services\SubscriptionService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('starts a trialing subscription with a trial end date for a new tenant', function () {
    $tenant = Tenant::factory()->create();
    $plan = Plan::factory()->create(['key' => 'starter', 'is_active' => true]);

    $subscription = app(SubscriptionService::class)->startTrial($tenant, 'starter');

    expect($subscription->id)->toBeGreaterThan(0)
        ->and($subscription->status)->toBe(Subscription::STATUS_TRIALING)
        ->and($subscription->trial_ends_at)->not->toBeEmpty()
        ->and($subscription->plan_id)->toBe($plan->id);
});

it('does not overwrite an existing subscription when starting a trial', function () {
    $tenant = Tenant::factory()->create();
    $plan = Plan::factory()->create(['key' => 'growth', 'is_active' => true]);
    $existing = Subscription::factory()->create(['tenant_id' => $tenant->id, 'plan_id' => $plan->id, 'status' => Subscription::STATUS_ACTIVE]);

    $subscription = app(SubscriptionService::class)->startTrial($tenant, 'growth');

    expect($subscription?->id)->toBe($existing->id)
        ->and($subscription->status)->toBe(Subscription::STATUS_ACTIVE);
});

it('assigns a trial plan and records the trial entitlement window', function () {
    $tenant = Tenant::factory()->create();
    $plan = Plan::factory()->create(['is_active' => true]);
    $actor = User::factory()->create();

    $subscription = app(SubscriptionService::class)->assignPlan($tenant, $plan->id, $actor->id, 'Platform onboarding');

    expect($subscription->status)->toBe(Subscription::STATUS_TRIALING)
        ->and($subscription->plan_id)->toBe($plan->id)
        ->and($subscription->items)->toHaveCount(1)
        ->and($subscription->items->first()->item_type)->toBe('plan')
        ->and($subscription->items->first()->price_minor)->toBe(0);
});

it('records a prorated plan item when moving an existing subscription to a new plan', function () {
    $tenant = Tenant::factory()->create();
    $plan = Plan::factory()->create(['is_active' => true]);
    $subscription = Subscription::factory()->create([
        'tenant_id' => $tenant->id,
        'plan_id' => $plan->id,
        'status' => Subscription::STATUS_ACTIVE,
        'current_period_ends_at' => now()->addDays(20),
    ]);
    $newPlan = Plan::factory()->create(['is_active' => true]);
    $actor = User::factory()->create();

    $moved = app(SubscriptionService::class)->assignPlan($tenant, $newPlan->id, $actor->id, 'Platform plan change');

    expect($moved->fresh()->status)->toBe(Subscription::STATUS_ACTIVE)
        ->and($moved->fresh()->plan_id)->toBe($newPlan->id)
        ->and($moved->items()->where('item_type', 'plan')->count())->toBe(1);
});
