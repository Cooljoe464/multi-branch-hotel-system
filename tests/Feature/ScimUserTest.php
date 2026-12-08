<?php

use App\Models\ApiConsumer;
use App\Models\Branch;
use App\Models\User;
use App\Support\TenantDatabaseContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->branch = Branch::factory()->create(['timezone' => 'Africa/Lagos']);
});

function scimConsumer(Branch $branch, array $scopes): ApiConsumer
{
    return ApiConsumer::create([
        'name' => 'SCIM Directory Consumer',
        'branch_id' => $branch->id,
        'branch_ids' => null,
        'scopes' => $scopes,
        'is_active' => true,
    ]);
}

function scimBearer(ApiConsumer $consumer): string
{
    return $consumer->createToken('scim-token', $consumer->tokenAbilities(), now()->addYear())->plainTextToken;
}

it('rejects scim directory requests without a bearer token', function () {
    $this->getJson('/api/scim/v2/Users')->assertUnauthorized();
});

it('provisions a scim user from the directory', function () {
    $consumer = scimConsumer($this->branch, ['scim.manage']);
    $token = scimBearer($consumer);
    $subject = (string) Str::uuid();

    $response = $this->withToken($token)->postJson('/api/scim/v2/Users', [
        'schemas' => ['urn:ietf:params:scim:schemas:core:2.0:User'],
        'id' => $subject,
        'userName' => 'directory.user@example.com',
        'name' => ['givenName' => 'Dir', 'familyName' => 'User'],
        'active' => true,
    ]);

    $response->assertCreated();
    expect($response->json('userName'))->toBe('directory.user@example.com');

    $user = User::query()->where('sso_issuer', 'scim')->where('sso_subject', $subject)->first();

    expect($user)->not->toBeNull()
        ->and($user?->email)->toBe('directory.user@example.com');
});

it('lists scim provisioned users for the consumer tenant', function () {
    $consumer = scimConsumer($this->branch, ['scim.manage']);
    $token = scimBearer($consumer);

    $response = $this->withToken($token)->getJson('/api/scim/v2/Users');

    $response->assertOk();
});

function scimProvisioned(Branch $branch, string $email): User
{
    $user = User::factory()->create([
        'email' => $email,
        'branch_id' => $branch->id,
        'sso_issuer' => 'scim',
        'sso_subject' => (string) Str::uuid(),
    ]);
    $user->branches()->attach($branch->id);

    return $user;
}

it('provisions new directory users onto the directory\'s own property', function () {
    $token = scimBearer(scimConsumer($this->branch, ['scim.manage']));

    $this->withToken($token)->postJson('/api/scim/v2/Users', [
        'id' => (string) Str::uuid(),
        'userName' => 'new.hire@example.com',
        'name' => ['givenName' => 'New', 'familyName' => 'Hire'],
    ])->assertCreated();

    $user = User::where('email', 'new.hire@example.com')->sole();

    expect($user->branches()->pluck('branches.id')->all())->toBe([$this->branch->id])
        ->and($user->name)->toBe('New Hire');
});

it('updates a user the directory provisioned', function () {
    $token = scimBearer(scimConsumer($this->branch, ['scim.manage']));
    $user = scimProvisioned($this->branch, 'old@example.com');

    $this->withToken($token)
        ->patchJson('/api/scim/v2/Users/'.$user->id, ['userName' => 'renamed@example.com'])
        ->assertOk();

    expect($user->fresh()->email)->toBe('renamed@example.com');
});

it('refuses to touch accounts outside the directory\'s reach', function (string $method) {
    $token = scimBearer(scimConsumer($this->branch, ['scim.manage']));

    $localAccount = User::factory()->create(['email' => 'local@example.com', 'branch_id' => $this->branch->id]);
    $localAccount->branches()->attach($this->branch->id);
    $otherTenantDirectoryUser = scimProvisioned(Branch::factory()->create(), 'other.tenant@example.com');
    $platformOwner = scimProvisioned($this->branch, 'owner@example.com');
    $platformOwner->forceFill(['is_global_admin' => true])->save();

    foreach ([$localAccount, $otherTenantDirectoryUser, $platformOwner] as $target) {
        $this->withToken($token)
            ->json($method, '/api/scim/v2/Users/'.$target->id, ['userName' => 'attacker@evil.test'])
            ->assertNotFound();

        expect($target->fresh()?->email)->toBe($target->email);
    }
})->with(['GET', 'PUT', 'PATCH', 'DELETE']);

it('refuses to take over a subject another directory provisioned', function () {
    $otherBranch = Branch::factory()->create();
    $victim = scimProvisioned($otherBranch, 'victim@example.com');
    $token = scimBearer(scimConsumer($this->branch, ['scim.manage']));

    $this->withToken($token)->postJson('/api/scim/v2/Users', [
        'id' => $victim->sso_subject,
        'userName' => 'attacker@evil.test',
    ])->assertStatus(409);

    expect($victim->fresh()->email)->toBe('victim@example.com');
});

it('lists only the directory\'s own users', function () {
    $token = scimBearer(scimConsumer($this->branch, ['scim.manage']));
    $own = scimProvisioned($this->branch, 'own@example.com');
    scimProvisioned(Branch::factory()->create(), 'foreign@example.com');

    $this->withToken($token)->getJson('/api/scim/v2/Users')
        ->assertOk()
        ->assertJsonCount(1, 'resources')
        ->assertJsonPath('resources.0.id', (string) $own->id);
});

it('stops an api consumer id from matching a user id under row-level security', function () {
    $sameIdUser = User::factory()->create(['branch_id' => Branch::factory()->create()->id]);

    // A consumer whose id happens to equal the user's id puts that id in app.user_id.
    $visible = app(TenantDatabaseContext::class)->run(
        $sameIdUser->id,
        null,
        fn (): bool => withRlsRuntimeRole(fn (): bool => User::whereKey($sameIdUser->id)->exists()),
        actorType: 'api_consumer',
    );

    expect($visible)->toBeFalse();
});

it('revokes a scim provisioned user on delete', function () {
    $consumer = scimConsumer($this->branch, ['scim.manage']);
    $token = scimBearer($consumer);
    $subject = (string) Str::uuid();

    $created = $this->withToken($token)->postJson('/api/scim/v2/Users', [
        'schemas' => ['urn:ietf:params:scim:schemas:core:2.0:User'],
        'id' => $subject,
        'userName' => 'directory.user@example.com',
        'name' => ['givenName' => 'Dir', 'familyName' => 'User'],
        'active' => true,
    ]);

    $created->assertCreated();
    $user = User::query()->where('sso_issuer', 'scim')->where('sso_subject', $subject)->first();

    expect($user)->not->toBeNull();

    $this->withToken($token)->deleteJson('/api/scim/v2/Users/'.$user->id)->assertOk();

    expect(User::query()->where('id', $user->id)->exists())->toBeFalse();
});
