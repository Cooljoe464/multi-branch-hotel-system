<?php

use App\Models\BillingInvoice;
use App\Models\BillingInvoiceLine;
use App\Models\Branch;
use App\Models\Tenant;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(RefreshDatabase::class);

function platformStatementHead(TestCase $test): User
{
    $test->seed(RoleSeeder::class);
    $user = User::factory()->create([
        'is_global_admin' => true,
        'two_factor_confirmed_at' => now(),
        'two_factor_secret' => 'JBSWY3DPEHPK3PXP',
    ]);
    $user->assignRole('Global Admin');

    return $user;
}

test('forbids a user without platform access from the hotel statement', function () {
    $tenant = Tenant::factory()->create();

    $this->actingAs(User::factory()->create())
        ->get("/platform/tenants/{$tenant->id}/statement")
        ->assertForbidden();
});

test('the consolidated statement rolls every branch invoice into hotel totals', function () {
    $this->withoutVite();
    $this->actingAs(platformStatementHead($this));

    $tenant = Tenant::factory()->create();
    $first = Branch::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Head Office']);
    $second = Branch::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Annex']);

    $firstInvoice = BillingInvoice::factory()->create([
        'tenant_id' => $tenant->id,
        'branch_id' => $first->id,
        'number' => 'HOS-A',
        'status' => BillingInvoice::STATUS_ISSUED,
        'subtotal_minor' => 1_000_000,
        'tax_minor' => 75_000,
        'total_minor' => 1_075_000,
    ]);
    BillingInvoiceLine::create([
        'tenant_id' => $tenant->id,
        'branch_id' => $first->id,
        'billing_invoice_id' => $firstInvoice->id,
        'description' => 'Starter plan',
        'quantity' => 1,
        'unit_amount_minor' => 1_000_000,
        'amount_minor' => 1_000_000,
    ]);

    BillingInvoice::factory()->create([
        'tenant_id' => $tenant->id,
        'branch_id' => $second->id,
        'number' => 'HOS-B',
        'status' => BillingInvoice::STATUS_PAID,
        'subtotal_minor' => 2_000_000,
        'tax_minor' => 150_000,
        'total_minor' => 2_150_000,
    ]);

    // A void invoice must not count towards the statement.
    BillingInvoice::factory()->create([
        'tenant_id' => $tenant->id,
        'branch_id' => $first->id,
        'status' => BillingInvoice::STATUS_VOID,
    ]);

    $response = $this->get("/platform/tenants/{$tenant->id}/statement");

    $response->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('platform/Tenants/Statement')
            ->where('tenant.name', $tenant->name)
            ->where('totals.total_minor', 3_225_000)
            ->where('totals.outstanding_minor', 1_075_000)
            ->where('totals.paid_minor', 2_150_000)
            ->where('totals.invoice_count', 2)
            ->has('branches', 2)
            ->where('branches.0.name', 'Head Office')
            ->where('branches.0.total_minor', 1_075_000)
            ->where('branches.1.name', 'Annex')
            ->where('branches.1.total_minor', 2_150_000)
            ->where('branches.0.invoices.0.number', 'HOS-A')
            ->where('branches.0.invoices.0.lines.0.description', 'Starter plan'),
        );
});

test('the consolidated statement respects the selected billing month', function () {
    $this->withoutVite();
    $this->actingAs(platformStatementHead($this));

    $tenant = Tenant::factory()->create();
    $branch = Branch::factory()->create(['tenant_id' => $tenant->id]);

    BillingInvoice::factory()->create([
        'tenant_id' => $tenant->id,
        'branch_id' => $branch->id,
        'period_start' => now()->subMonth()->startOfMonth()->toDateString(),
        'period_end' => now()->subMonth()->endOfMonth()->toDateString(),
        'total_minor' => 500_000,
    ]);

    $this->get("/platform/tenants/{$tenant->id}/statement")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('totals.invoice_count', 0)
            ->where('totals.total_minor', 0),
        );

    $lastMonth = now()->subMonth()->format('Y-m');

    $this->get("/platform/tenants/{$tenant->id}/statement?period={$lastMonth}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('period.key', $lastMonth)
            ->where('totals.invoice_count', 1)
            ->where('totals.total_minor', 500_000),
        );
});
