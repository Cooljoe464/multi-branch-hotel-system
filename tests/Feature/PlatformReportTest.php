<?php

use App\Models\BillingInvoice;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

uses(RefreshDatabase::class);

function platformReportUser(TestCase $test, array $roles = ['Platform Head'], bool $globalAdmin = true): User
{
    $test->seed(RoleSeeder::class);
    $user = User::factory()->create([
        'is_global_admin' => $globalAdmin,
        'two_factor_confirmed_at' => now(),
        'two_factor_secret' => 'JBSWY3DPEHPK3PXP',
    ]);

    foreach ($roles as $role) {
        $user->assignRole($role);
    }

    return $user;
}

test('forbids a user without the reports permission', function () {
    $this->actingAs(User::factory()->create())->get('/platform/reports')->assertForbidden();
});

test('reports recurring revenue, plan mix and overdue receivables', function () {
    $plan = Plan::factory()->create([
        'name' => 'Growth',
        'monthly_price_minor' => 5_000_000,
        'currency' => 'NGN',
    ]);
    $subscription = Subscription::factory()->create([
        'plan_id' => $plan->id,
        'status' => Subscription::STATUS_ACTIVE,
    ]);

    BillingInvoice::factory()->overdue()->create([
        'tenant_id' => $subscription->tenant_id,
        'subscription_id' => $subscription->id,
    ]);

    $this->actingAs(platformReportUser($this))
        ->get('/platform/reports')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('platform/Reports')
            ->where('summary.mrr.0.currency', 'NGN')
            ->where('summary.mrr.0.amount_minor', 5_000_000)
            ->where('summary.receivables.count', 1)
            ->where('summary.receivables.overdue_count', 1)
            ->where('summary.plan_mix.0.plan', 'Growth')
            ->where('summary.plan_mix.0.active', 1)
        );
});

test('a billing admin can view reports but cannot export them', function () {
    $this->actingAs(platformReportUser($this, ['Billing Admin'], false))
        ->get('/platform/reports')
        ->assertOk();

    $this->actingAs(platformReportUser($this, ['Billing Admin'], false))
        ->get('/platform/reports/export')
        ->assertForbidden();
});

test('a platform head can export the revenue report as csv', function () {
    $this->actingAs(platformReportUser($this))
        ->get('/platform/reports/export')
        ->assertOk()
        ->assertHeader('content-type', 'text/csv; charset=UTF-8');
});
