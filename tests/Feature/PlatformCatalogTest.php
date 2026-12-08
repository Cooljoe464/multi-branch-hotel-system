<?php

use App\Models\Addon;
use App\Models\ApprovalRequest;
use App\Models\Feature;
use App\Models\Module;
use App\Models\Plan;
use App\Models\PlanPrice;
use App\Models\PlanVersion;
use App\Models\PlatformAuditEvent;
use App\Models\User;
use App\Services\Platform\ApprovalService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(RefreshDatabase::class);

function platformCatalogUser(TestCase $test, array $roles = ['Catalog Manager']): User
{
    $test->seed(RoleSeeder::class);
    $user = User::factory()->create([
        'two_factor_confirmed_at' => now(),
        'two_factor_secret' => 'JBSWY3DPEHPK3PXP',
    ]);

    foreach ($roles as $role) {
        $user->assignRole($role);
    }

    return $user;
}

function platformCatalogFeature(array $overrides = []): Feature
{
    $module = Module::create([
        'key' => 'pos-'.strtolower(fake()->bothify('??##')),
        'name' => 'Point of Sale',
    ]);

    return Feature::create(array_merge([
        'module_id' => $module->id,
        'key' => 'pos.terminal',
        'name' => 'POS Terminal',
        'feature_type' => Feature::TYPE_BOOLEAN,
        'monetization_policy' => Feature::POLICY_INCLUDED,
        'is_required' => false,
        'is_priceable' => true,
        'is_active' => true,
    ], $overrides));
}

function platformCatalogVersion(bool $published = false): PlanVersion
{
    $plan = Plan::factory()->create([
        'monthly_price_minor' => 5_000_000,
        'currency' => 'NGN',
    ]);

    return PlanVersion::create([
        'plan_id' => $plan->id,
        'version' => 1,
        'key' => $plan->key,
        'name' => $plan->name,
        'status' => $published ? PlanVersion::STATUS_PUBLISHED : PlanVersion::STATUS_DRAFT,
        'published_at' => $published ? now() : null,
    ]);
}

test('forbids a user without catalog permission from the catalog surface', function () {
    $this->actingAs(User::factory()->create())->get('/platform/catalog')->assertForbidden();
});

test('allows a catalog manager to open the catalog surface', function () {
    $this->actingAs(platformCatalogUser($this))->get('/platform/catalog')->assertOk();
});

test('a mandatory feature can never be made priceable', function () {
    $this->actingAs(platformCatalogUser($this));
    $feature = platformCatalogFeature([
        'key' => 'core.audit',
        'monetization_policy' => Feature::POLICY_MANDATORY,
        'is_required' => true,
        'is_priceable' => false,
    ]);

    $this->post("/platform/catalog/features/{$feature->id}/priceability", [
        'is_priceable' => true,
        'reason' => 'Try to monetise a mandatory feature',
    ])->assertSessionHasErrors('catalog');

    expect($feature->fresh()->is_priceable)->toBeFalse();
});

test('a catalog manager can make an optional feature a paid module with an audit trail', function () {
    $user = platformCatalogUser($this);
    $this->actingAs($user);
    $feature = platformCatalogFeature(['is_priceable' => false]);

    $this->post("/platform/catalog/features/{$feature->id}/priceability", [
        'is_priceable' => true,
        'reason' => 'Sell the terminal module separately',
    ])->assertRedirect()->assertSessionHasNoErrors();

    expect($feature->fresh()->is_priceable)->toBeTrue()
        ->and(PlatformAuditEvent::query()->where('action', 'feature.priceability')->exists())->toBeTrue();
});

test('publishing a plan version needs an approved second approver', function () {
    $requester = platformCatalogUser($this);
    $this->actingAs($requester);
    $version = platformCatalogVersion();
    $approval = app(ApprovalService::class)->create(
        'platform.catalog.publish',
        ['plan_version_id' => $version->id],
        $requester,
    );

    $this->post("/platform/catalog/plan-versions/{$version->id}/publish", [
        'reason' => 'Publish pricing v1',
        'approval_request_id' => $approval->id,
    ])->assertSessionHasErrors('catalog');

    expect($version->fresh()->status)->toBe(PlanVersion::STATUS_DRAFT);
});

test('an approved second approver publishes the plan version', function () {
    $requester = platformCatalogUser($this);
    $approver = User::factory()->create(['is_global_admin' => true]);

    $version = platformCatalogVersion();
    $approval = app(ApprovalService::class)->create(
        'platform.catalog.publish',
        ['plan_version_id' => $version->id],
        $requester,
    );
    app(ApprovalService::class)->approve($approval, $approver);

    $this->actingAs($requester)
        ->post("/platform/catalog/plan-versions/{$version->id}/publish", [
            'reason' => 'Publish pricing v1',
            'approval_request_id' => $approval->id,
        ])->assertRedirect()->assertSessionHasNoErrors();

    expect($version->fresh()->status)->toBe(PlanVersion::STATUS_PUBLISHED)
        ->and(PlatformAuditEvent::query()->where('action', 'plan_version.publish')->exists())->toBeTrue();
});

test('a plan price change needs an approved second approver', function () {
    $this->actingAs(platformCatalogUser($this));
    $version = platformCatalogVersion(published: true);

    $this->post("/platform/catalog/plan-versions/{$version->id}/prices", [
        'amount_minor' => 6_000_000,
        'currency' => 'NGN',
        'interval' => 'monthly',
        'effective_from' => '2026-12-01',
        'reason' => 'Annual indexation',
    ])->assertSessionHasErrors('approval_request_id');

    expect(PlanPrice::query()->count())->toBe(0);
});

test('prices are inserted as new effective-dated rows and never rewritten', function () {
    $requester = platformCatalogUser($this);
    $approver = User::factory()->create(['is_global_admin' => true]);
    $version = platformCatalogVersion(published: true);

    $existing = PlanPrice::create([
        'plan_version_id' => $version->id,
        'amount_minor' => 5_000_000,
        'currency' => 'NGN',
        'interval' => 'monthly',
        'effective_from' => '2026-01-01',
        'status' => 'published',
        'created_by' => $requester->id,
    ]);

    $approval = app(ApprovalService::class)->create(
        'platform.catalog.price',
        ['plan_version_id' => $version->id],
        $requester,
    );
    app(ApprovalService::class)->approve($approval, $approver);

    $this->actingAs($requester)
        ->post("/platform/catalog/plan-versions/{$version->id}/prices", [
            'amount_minor' => 6_000_000,
            'currency' => 'NGN',
            'interval' => 'monthly',
            'effective_from' => '2026-12-01',
            'reason' => 'Annual indexation',
            'approval_request_id' => $approval->id,
        ])->assertRedirect()->assertSessionHasNoErrors();

    expect(PlanPrice::query()->count())->toBe(2)
        ->and($existing->fresh()->amount_minor)->toBe(5_000_000)
        ->and($existing->fresh()->effective_until)->toBeNull()
        ->and(PlanPrice::query()->where('amount_minor', 6_000_000)->exists())->toBeTrue()
        ->and(PlatformAuditEvent::query()->where('action', 'plan_price.set')->exists())->toBeTrue();
});

test('an add-on price change needs an approved second approver', function () {
    $requester = platformCatalogUser($this);
    $approver = User::factory()->create(['is_global_admin' => true]);
    $feature = platformCatalogFeature();
    $addon = Addon::create([
        'key' => 'pos-bundle',
        'name' => 'POS Bundle',
        'module_id' => $feature->module_id,
    ]);

    $approval = app(ApprovalService::class)->create(
        'platform.catalog.addon_price',
        ['addon_id' => $addon->id],
        $requester,
    );
    app(ApprovalService::class)->approve($approval, $approver);

    $this->actingAs($requester)
        ->post("/platform/catalog/addons/{$addon->id}/prices", [
            'amount_minor' => 250_000,
            'currency' => 'NGN',
            'interval' => 'monthly',
            'effective_from' => '2026-12-01',
            'reason' => 'Launch add-on price',
            'approval_request_id' => $approval->id,
        ])->assertRedirect()->assertSessionHasNoErrors();

    expect($addon->prices()->count())->toBe(1)
        ->and(PlatformAuditEvent::query()->where('action', 'addon_price.set')->exists())->toBeTrue();
});

test('a catalog manager can create a plan with an initial draft version and configure its features', function () {
    $manager = platformCatalogUser($this);
    $feature = platformCatalogFeature();

    $this->actingAs($manager)
        ->post('/platform/catalog/plans', [
            'name' => 'Enterprise',
            'key' => 'enterprise',
            'currency' => 'NGN',
            'features' => [
                [
                    'entitlement_key' => $feature->key,
                    'value_type' => 'boolean',
                    'value' => 'true',
                ],
            ],
            'reason' => 'Launch enterprise tier',
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $plan = Plan::query()->where('key', 'enterprise')->first();
    expect($plan)->not->toBeNull()
        ->and($plan->versions()->count())->toBe(1);

    $draft = $plan->versions()->first();
    expect($draft->status)->toBe(PlanVersion::STATUS_DRAFT)
        ->and($draft->features()->count())->toBe(1);

    $this->actingAs($manager)
        ->put("/platform/catalog/plan-versions/{$draft->id}/features", [
            'features' => [
                [
                    'entitlement_key' => $feature->key,
                    'value_type' => 'boolean',
                    'value' => 'true',
                ],
            ],
            'reason' => 'Assign POS module to enterprise v1',
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect($draft->features()->count())->toBe(1)
        ->and($draft->features()->first()->entitlement_key)->toBe($feature->key);
});

test('a catalog manager can draft a new plan version cloning features from an existing version', function () {
    $manager = platformCatalogUser($this);
    $feature = platformCatalogFeature();
    $v1 = platformCatalogVersion(published: true);
    $v1->features()->create([
        'entitlement_key' => $feature->key,
        'value_type' => 'boolean',
        'value' => 'true',
        'sort_order' => 0,
    ]);

    $this->actingAs($manager)
        ->post("/platform/catalog/plans/{$v1->plan_id}/versions", [
            'copy_from_version_id' => $v1->id,
            'reason' => 'Prepare v2 draft',
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $v2 = PlanVersion::query()->where('plan_id', $v1->plan_id)->where('version', 2)->first();
    expect($v2)->not->toBeNull()
        ->and($v2->status)->toBe(PlanVersion::STATUS_DRAFT)
        ->and($v2->features()->count())->toBe(1);
});

test('a published plan version cannot have its features modified', function () {
    $manager = platformCatalogUser($this);
    $published = platformCatalogVersion(published: true);

    $this->actingAs($manager)
        ->put("/platform/catalog/plan-versions/{$published->id}/features", [
            'features' => [],
            'reason' => 'Attempted mutation',
        ])
        ->assertRedirect()
        ->assertSessionHasErrors('catalog');
});

test('a catalog manager can create an add-on with features', function () {
    $manager = platformCatalogUser($this);
    $feature = platformCatalogFeature();

    $this->actingAs($manager)
        ->post('/platform/catalog/addons', [
            'name' => 'Spa & Wellness',
            'key' => 'spa-wellness',
            'module_id' => $feature->module_id,
            'features' => [
                ['entitlement_key' => $feature->key, 'value' => 'true'],
            ],
            'reason' => 'Create spa add-on',
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $addon = Addon::query()->where('key', 'spa-wellness')->first();
    expect($addon)->not->toBeNull()
        ->and($addon->features()->count())->toBe(1);
});

test('dual-control approval request can be submitted and approved only by a second operator', function () {
    $requester = platformCatalogUser($this);
    $secondApprover = User::factory()->create([
        'two_factor_confirmed_at' => now(),
        'two_factor_secret' => 'JBSWY3DPEHPK3PXP',
    ]);
    $secondApprover->assignRole('Catalog Manager');

    $this->actingAs($requester)
        ->post('/platform/catalog/approvals', [
            'action' => 'catalog.plan.publish',
            'note' => 'Publish enterprise v1',
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $approval = ApprovalRequest::query()->latest('id')->first();
    expect($approval)->not->toBeNull()
        ->and($approval->status)->toBe(ApprovalRequest::STATUS_PENDING);

    // Self-approval is rejected by four-eyes rule
    $this->actingAs($requester)
        ->post("/platform/catalog/approvals/{$approval->id}/approve")
        ->assertRedirect()
        ->assertSessionHasErrors('catalog');

    // Second approver succeeds
    $this->actingAs($secondApprover)
        ->post("/platform/catalog/approvals/{$approval->id}/approve")
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect($approval->fresh()->status)->toBe(ApprovalRequest::STATUS_APPROVED);
});

test('a global admin can publish a plan version and set a price with only an audit reason', function () {
    $globalAdmin = platformCatalogUser($this);
    $globalAdmin->forceFill(['is_global_admin' => true])->save();
    $draft = platformCatalogVersion(published: false);

    $this->actingAs($globalAdmin)
        ->post("/platform/catalog/plan-versions/{$draft->id}/publish", [
            'reason' => 'Global admin publishing v1',
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect($draft->fresh()->status)->toBe(PlanVersion::STATUS_PUBLISHED);

    $this->actingAs($globalAdmin)
        ->post("/platform/catalog/plan-versions/{$draft->id}/prices", [
            'amount_minor' => 5_000_000,
            'currency' => 'NGN',
            'interval' => 'monthly',
            'effective_from' => '2026-12-01',
            'reason' => 'Global admin initial price',
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect($draft->prices()->count())->toBe(1)
        ->and(PlatformAuditEvent::query()->where('action', 'plan_version.publish')->exists())->toBeTrue()
        ->and(PlatformAuditEvent::query()->where('action', 'plan_price.set')->exists())->toBeTrue();
});

test('public pricing and home pages reflect platform owner plan edits and effective prices', function () {
    $globalAdmin = platformCatalogUser($this);
    $globalAdmin->forceFill(['is_global_admin' => true])->save();
    $published = platformCatalogVersion(published: true);
    $plan = $published->plan;

    $this->actingAs($globalAdmin)
        ->put("/platform/catalog/plans/{$plan->id}", [
            'name' => 'Boutique Pro',
            'description' => 'Tailored for boutique hotels.',
            'highlights' => ['Up to 30 rooms', '24/7 WhatsApp concierge'],
            'sort_order' => 1,
            'is_active' => true,
            'is_enterprise' => false,
            'reason' => 'Update public plan copy',
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $this->actingAs($globalAdmin)
        ->post("/platform/catalog/plan-versions/{$published->id}/prices", [
            'amount_minor' => 7_500_000,
            'currency' => 'NGN',
            'interval' => 'monthly',
            'effective_from' => now()->subDay()->toDateString(),
            'reason' => 'New monthly rate',
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $this->actingAs($globalAdmin)
        ->post("/platform/catalog/plan-versions/{$published->id}/prices", [
            'amount_minor' => 72_000_000,
            'currency' => 'NGN',
            'interval' => 'annual',
            'effective_from' => now()->subDay()->toDateString(),
            'reason' => 'Explicit annual rate',
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $pricingProps = $this->get(route('marketing.pricing'))
        ->assertOk()
        ->viewData('page')['props'];

    $publicPlan = collect($pricingProps['plans'])->firstWhere('key', $plan->key);

    expect($publicPlan)->not->toBeNull()
        ->and($publicPlan['name'])->toBe('Boutique Pro')
        ->and($publicPlan['description'])->toBe('Tailored for boutique hotels.')
        ->and($publicPlan['highlights'])->toBe(['Up to 30 rooms', '24/7 WhatsApp concierge'])
        ->and($publicPlan['monthly_price_minor'])->toBe(7_500_000)
        ->and($publicPlan['annual_price_minor'])->toBe(72_000_000)
        ->and($publicPlan['annual_monthly_equivalent_minor'])->toBe(6_000_000);

    $homeProps = $this->get(route('home'))
        ->assertOk()
        ->viewData('page')['props'];

    $homePlan = collect($homeProps['home']['plans'])->firstWhere('key', $plan->key);
    expect($homePlan['monthly_price_minor'])->toBe(7_500_000);

    // Deactivating the plan hides it from the public pricing page
    $this->actingAs($globalAdmin)
        ->put("/platform/catalog/plans/{$plan->id}", [
            'name' => 'Boutique Pro',
            'is_active' => false,
            'reason' => 'Retire plan from public page',
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $afterHideProps = $this->get(route('marketing.pricing'))
        ->assertOk()
        ->viewData('page')['props'];

    expect(collect($afterHideProps['plans'])->firstWhere('key', $plan->key))->toBeNull();
});

test('editing a plan syncs selected features onto a draft version', function () {
    $globalAdmin = platformCatalogUser($this);
    $globalAdmin->forceFill(['is_global_admin' => true])->save();
    $feature = platformCatalogFeature();
    $published = platformCatalogVersion(published: true);
    $plan = $published->plan;

    $this->actingAs($globalAdmin)
        ->put("/platform/catalog/plans/{$plan->id}", [
            'name' => $plan->name,
            'features' => [
                [
                    'entitlement_key' => $feature->key,
                    'value_type' => 'boolean',
                    'value' => 'true',
                ],
            ],
            'reason' => 'Attach module feature via Edit Plan',
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $draft = $plan->versions()->where('status', PlanVersion::STATUS_DRAFT)->first();

    expect($draft)->not->toBeNull()
        ->and($draft->features()->count())->toBe(1)
        ->and($draft->features()->first()->entitlement_key)->toBe($feature->key);
});
