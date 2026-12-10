<?php

use App\Models\BillingInvoice;
use App\Models\BillingPaymentClaim;
use App\Models\Branch;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Models\User;
use App\Services\BillingService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RoleSeeder::class);
});

/**
 * @return array{branch: Branch, user: User, subscription: Subscription, invoice: BillingInvoice}
 */
function billingClaimTenant(): array
{
    $tenant = Tenant::factory()->create();
    $branch = Branch::factory()->for($tenant)->create();
    $plan = Plan::factory()->create(['key' => 'growth', 'name' => 'Growth', 'monthly_price_minor' => 5_000_000, 'currency' => 'NGN']);

    $subscription = Subscription::factory()
        ->for($tenant)
        ->for($plan)
        ->create(['branch_id' => $branch->id, 'status' => Subscription::STATUS_ACTIVE]);

    $invoice = app(BillingService::class)->generateInvoice($subscription, now());

    $user = User::factory()->create(['branch_id' => $branch->id]);
    $user->assignRole('Property Owner');
    $user->branches()->syncWithoutDetaching([$branch->id]);

    return compact('tenant', 'branch', 'subscription', 'invoice', 'user');
}

function globalBillingManager(): User
{
    $owner = User::factory()->withTwoFactor()->create(['is_global_admin' => true]);
    $owner->assignRole('Global Admin');

    return $owner;
}

function billingAdminUser(): User
{
    $admin = User::factory()->withTwoFactor()->create(['is_global_admin' => false]);
    $admin->assignRole('Billing Admin');

    return $admin;
}

test('a tenant submits a bank transfer claim for the invoice total', function () {
    ['invoice' => $invoice, 'user' => $user] = billingClaimTenant();

    $this->actingAs($user)->post("/billing/invoices/{$invoice->id}/claims", [
        'reference' => 'TRF-1',
        'amount_minor' => $invoice->total_minor,
        'paid_on' => now()->toDateString(),
        'note' => 'Transfer done',
    ])->assertRedirect()->assertSessionHas('success');

    $claim = BillingPaymentClaim::query()->where('reference', 'TRF-1')->first();

    expect($claim)->not->toBeNull()
        ->and($claim->status)->toBe(BillingPaymentClaim::STATUS_PENDING)
        ->and($claim->amount_minor)->toBe($invoice->total_minor);

    // A wrong amount is refused.
    $this->actingAs($user)->post("/billing/invoices/{$invoice->id}/claims", [
        'reference' => 'TRF-2',
        'amount_minor' => $invoice->total_minor - 1,
        'paid_on' => now()->toDateString(),
    ])->assertSessionHasErrors('payment');

    // A second claim on the same invoice is refused.
    $this->actingAs($user)->post("/billing/invoices/{$invoice->id}/claims", [
        'reference' => 'TRF-3',
        'amount_minor' => $invoice->total_minor,
        'paid_on' => now()->toDateString(),
    ])->assertSessionHasErrors('payment');
});

test('a platform billing manager confirms the claim and marks the invoice paid', function () {
    ['invoice' => $invoice] = billingClaimTenant();

    $claim = BillingPaymentClaim::create([
        'tenant_id' => $invoice->tenant_id,
        'branch_id' => $invoice->branch_id,
        'billing_invoice_id' => $invoice->id,
        'reference' => 'TRF-9',
        'amount_minor' => $invoice->total_minor,
        'currency' => $invoice->currency,
        'paid_on' => now()->toDateString(),
        'status' => BillingPaymentClaim::STATUS_PENDING,
    ]);

    $this->actingAs(globalBillingManager())->post("/platform/billing-claims/{$claim->id}/confirm", [
        'reason' => 'Bank transfer matched',
    ])->assertRedirect()->assertSessionHas('success');

    expect($claim->fresh()->status)->toBe(BillingPaymentClaim::STATUS_CONFIRMED)
        ->and($invoice->fresh()->status)->toBe(BillingInvoice::STATUS_PAID)
        ->and($invoice->fresh()->paid_at)->not->toBeNull();
});

test('a billing admin who is not a global admin can still confirm a claim', function () {
    ['invoice' => $invoice] = billingClaimTenant();

    $claim = BillingPaymentClaim::create([
        'tenant_id' => $invoice->tenant_id,
        'branch_id' => $invoice->branch_id,
        'billing_invoice_id' => $invoice->id,
        'reference' => 'TRF-7',
        'amount_minor' => $invoice->total_minor,
        'currency' => $invoice->currency,
        'paid_on' => now()->toDateString(),
        'status' => BillingPaymentClaim::STATUS_PENDING,
    ]);

    // Claims are tenant-isolated by row-level security; the platform console
    // resolves them inside a global-admin context after authorization.
    $this->actingAs(billingAdminUser())->post("/platform/billing-claims/{$claim->id}/confirm", [
        'reason' => 'Bank transfer matched',
    ])->assertRedirect()->assertSessionHas('success');

    expect($claim->fresh()->status)->toBe(BillingPaymentClaim::STATUS_CONFIRMED)
        ->and($invoice->fresh()->status)->toBe(BillingInvoice::STATUS_PAID);
});

test('a platform billing manager can reject a claim', function () {
    ['invoice' => $invoice] = billingClaimTenant();

    $claim = BillingPaymentClaim::create([
        'tenant_id' => $invoice->tenant_id,
        'branch_id' => $invoice->branch_id,
        'billing_invoice_id' => $invoice->id,
        'reference' => 'TRF-8',
        'amount_minor' => $invoice->total_minor,
        'currency' => $invoice->currency,
        'paid_on' => now()->toDateString(),
        'status' => BillingPaymentClaim::STATUS_PENDING,
    ]);

    $this->actingAs(globalBillingManager())->post("/platform/billing-claims/{$claim->id}/reject", [
        'reason' => 'Not received',
    ])->assertRedirect()->assertSessionHas('success');

    expect($claim->fresh()->status)->toBe(BillingPaymentClaim::STATUS_REJECTED)
        ->and($invoice->fresh()->status)->toBe(BillingInvoice::STATUS_ISSUED);
});
