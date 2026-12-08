<?php

use App\Models\Invite;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

test('the invite gated registration screen renders without an invite', function () {
    $response = $this->get(route('register'));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->component('auth/InviteAccept')
        ->where('error', 'An invitation is required to create an account. Ask the property owner for an invite link.')
        ->has('passwordRules'));
});

test('the invite gated registration screen renders a pending invite', function () {
    $invite = Invite::factory()->create([
        'email' => 'frontdesk@example.com',
    ]);

    $response = $this->get(route('register', ['invite' => $invite->token]));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->component('auth/InviteAccept')
        ->where('invite.email', $invite->email)
        ->where('invite.branch', $invite->branch->name)
        ->where('invite.role', $invite->role)
        ->where('invite.status', 'pending')
        ->where('error', null));
});

test('the invite gated registration screen renders an error for an expired invite', function () {
    $invite = Invite::factory()->expired()->create();

    $response = $this->get(route('register', ['invite' => $invite->token]));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->component('auth/InviteAccept')
        ->where('error', 'This invitation has expired or been revoked.'));
});

test('a user cannot create an account without an invite', function () {
    $response = $this->post(route('register.store'), [
        'name' => 'No Invite',
        'email' => 'no-invite@example.com',
        'password' => 'password123',
        'password_confirmation' => 'password123',
    ]);

    $response->assertRedirect(route('login'));
    $this->assertGuest();
    $this->assertDatabaseCount('users', 0);
});

test('a user cannot create an account with an unknown invite token', function () {
    $response = $this->post(route('register.store'), [
        'invite' => (string) Str::uuid(),
        'name' => 'No Invite',
        'email' => 'no-invite@example.com',
        'password' => 'password123',
        'password_confirmation' => 'password123',
    ]);

    $response->assertRedirect(route('login'));
    $this->assertGuest();
    $this->assertDatabaseCount('users', 0);
});

test('an invited user cannot create an account when the email does not match the invite', function () {
    $invite = Invite::factory()->create([
        'email' => 'frontdesk@example.com',
    ]);

    $response = $this->from(route('register'))
        ->post(route('register.store'), [
            'invite' => $invite->token,
            'name' => 'Someone Else',
            'email' => 'someone-else@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ]);

    $response->assertRedirect(route('register'));
    $this->assertGuest();
    $this->assertDatabaseMissing('users', ['email' => 'someone-else@example.com']);
});

test('an invited user can accept the invite and create their account', function () {
    $invite = Invite::factory()->create([
        'email' => 'frontdesk@example.com',
        'expires_at' => now()->addDays(7),
    ]);

    $response = $this->from(route('register'))
        ->post(route('register.store'), [
            'invite' => $invite->token,
            'name' => 'Front Desk User',
            'email' => 'frontdesk@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ]);

    $response->assertRedirect();
    $this->assertAuthenticated();
    $this->assertDatabaseHas('users', ['email' => 'frontdesk@example.com']);

    $user = User::query()->where('email', 'frontdesk@example.com')->first();
    expect($user)->not->toBeNull()
        ->and($user->email_verified_at)->not->toBeNull();

    expect($invite->fresh()->status)->toBe('accepted')
        ->and($invite->fresh()->accepted_at)->not->toBeNull();
});

test('an invited user receives the invited role on acceptance', function () {
    $this->seed(RoleSeeder::class);

    $invite = Invite::factory()->create([
        'email' => 'frontdesk@example.com',
        'expires_at' => now()->addDays(7),
    ]);

    $this->from(route('register'))
        ->post(route('register.store'), [
            'invite' => $invite->token,
            'name' => 'Front Desk User',
            'email' => 'frontdesk@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])
        ->assertRedirect();

    $user = User::query()->where('email', 'frontdesk@example.com')->first();

    $this->assertNotNull($user);
    $this->assertTrue($user->hasRole('Front Desk'));
});

test('an invited user must provide a confirmed password', function () {
    $invite = Invite::factory()->create([
        'email' => 'frontdesk@example.com',
    ]);

    $response = $this->from(route('register'))
        ->post(route('register.store'), [
            'invite' => $invite->token,
            'name' => 'Front Desk User',
            'email' => 'frontdesk@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password456',
        ]);

    $response->assertRedirect(route('register'));
    $this->assertGuest();
    $this->assertDatabaseMissing('users', ['email' => 'frontdesk@example.com']);
});
