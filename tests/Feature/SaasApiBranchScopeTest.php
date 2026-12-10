<?php

use App\Models\ApiConsumer;
use App\Models\BillingInvoice;
use App\Models\Branch;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * A multi-property consumer: it reaches several branches and must name the
 * branch it wants via X-Branch-Id.
 */
function saasMultiBranchToken(Branch $first, Branch $second, array $scopes = ['saas.view']): string
{
    $consumer = ApiConsumer::create([
        'name' => 'Multi Branch Consumer',
        'branch_id' => null,
        'branch_ids' => [$first->id, $second->id],
        'scopes' => $scopes,
        'is_active' => true,
    ]);

    return $consumer->createToken('test', $consumer->tokenAbilities())->plainTextToken;
}

test('a multi-property token requires X-Branch-Id', function () {
    $tenant = Tenant::factory()->create();
    $branchA = Branch::factory()->for($tenant)->create();
    $branchB = Branch::factory()->for($tenant)->create();

    $token = saasMultiBranchToken($branchA, $branchB);

    $this->withToken($token)->getJson('/api/v1/saas/subscription')->assertStatus(422);
});

test('a multi-property token is scoped to the requested branch', function () {
    $tenant = Tenant::factory()->create();
    $branchA = Branch::factory()->for($tenant)->create();
    $branchB = Branch::factory()->for($tenant)->create();

    $token = saasMultiBranchToken($branchA, $branchB);

    $plan = Plan::factory()->create();

    $subscriptionA = Subscription::factory()->for($tenant)->for($plan)->create(['branch_id' => $branchA->id]);
    $subscriptionB = Subscription::factory()->for($tenant)->for($plan)->create(['branch_id' => $branchB->id]);

    $invoiceA = BillingInvoice::factory()->for($subscriptionA)->create([
        'tenant_id' => $tenant->id,
        'branch_id' => $branchA->id,
    ]);
    $invoiceB = BillingInvoice::factory()->for($subscriptionB)->create([
        'tenant_id' => $tenant->id,
        'branch_id' => $branchB->id,
    ]);

    $this->withToken($token)
        ->withHeaders(['X-Branch-Id' => $branchA->id])
        ->getJson('/api/v1/saas/subscription')
        ->assertOk()
        ->assertJsonPath('data.branch_id', $branchA->id);

    $this->withToken($token)
        ->withHeaders(['X-Branch-Id' => $branchA->id])
        ->getJson('/api/v1/saas/invoices')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.number', $invoiceA->number);
});

test('a token cannot read a branch outside its scope', function () {
    $tenant = Tenant::factory()->create();
    $branchA = Branch::factory()->for($tenant)->create();
    $branchB = Branch::factory()->for($tenant)->create();

    $consumer = ApiConsumer::create([
        'name' => 'Single Branch Consumer',
        'branch_id' => $branchA->id,
        'branch_ids' => null,
        'scopes' => ['saas.view'],
        'is_active' => true,
    ]);

    $token = $consumer->createToken('test', $consumer->tokenAbilities())->plainTextToken;

    $this->withToken($token)
        ->withHeaders(['X-Branch-Id' => $branchB->id])
        ->getJson('/api/v1/saas/subscription')
        ->assertStatus(403);
});
