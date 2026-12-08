<?php

use App\Models\Branch;
use App\Models\PaymentConnection;
use App\Models\RatePlan;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\User;
use App\Services\PaymentService;
use App\Services\PublicApiKeyService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

it('renders CSP-protected embedded inline checkout view when checkout_mode is embedded_inline', function (): void {
    Http::preventStrayRequests();
    Http::fake([
        'https://api.stripe.com/v1/checkout/sessions' => Http::response([
            'id' => 'cs_test_inline_1',
            'url' => 'https://checkout.stripe.com/c/pay/cs_test_inline_1',
        ]),
    ]);

    $branch = Branch::factory()->create(['currency_code' => 'USD']);
    $roomType = RoomType::factory()->create(['branch_id' => $branch->id, 'is_active' => true]);
    Room::factory()->create(['branch_id' => $branch->id, 'room_type_id' => $roomType->id, 'status' => 'available']);
    RatePlan::factory()->forBranch($branch->id)->bar()->create([
        'code' => 'INL'.Str::upper(Str::random(5)),
        'rate_multiplier' => 1,
        'valid_from' => now()->subYear()->toDateString(),
        'valid_to' => null,
    ]);
    PaymentConnection::factory()->forBranch($branch)->create([
        'provider' => 'stripe',
        'mode' => 'test',
        'checkout_mode' => 'embedded_inline',
        'public_key' => 'pk_test_inline_123',
        'secret_key' => 'sk_test_inline_123',
        'is_default' => true,
    ]);

    ['secret' => $secret] = app(PublicApiKeyService::class)->issue($branch, [
        'type' => 'secret',
        'environment' => 'test',
        'scopes' => ['availability.view', 'holds.create', 'payments.create'],
    ]);

    $quote = $this->withHeaders(['X-API-Key' => $secret, 'X-Idempotency-Key' => 'inl-quote'])
        ->postJson('/public/v1/quotes', [
            'room_type_id' => $roomType->id,
            'check_in' => now()->addDays(4)->toDateString(),
            'check_out' => now()->addDays(6)->toDateString(),
        ])->assertOk();

    $hold = $this->withHeaders(['X-API-Key' => $secret, 'X-Idempotency-Key' => 'inl-hold'])
        ->postJson('/public/v1/holds', [
            'quote_token' => $quote->json('data.quote_token'),
            'session_id' => 'inl-session',
        ])->assertCreated();

    $created = $this->withHeaders(['X-API-Key' => $secret, 'X-Idempotency-Key' => 'inl-intent'])
        ->postJson('/public/v1/payments/intents', [
            'hold_id' => $hold->json('data.id'),
            'guest_name' => 'Inline Guest',
            'guest_email' => 'inline@example.test',
            'adults' => 1,
            'children' => 0,
        ])->assertCreated();

    $intentId = $created->json('data.id');
    $token = $created->json('data.booking_access_token');

    $response = $this->get("/checkout/{$intentId}?token={$token}")
        ->assertOk()
        ->assertHeader('Content-Security-Policy')
        ->assertSee('https://js.stripe.com/v3/')
        ->assertSee('Secure Stripe Checkout');

    expect((string) $response->headers->get('Content-Security-Policy'))
        ->toContain('https://js.stripe.com');
});

it('completes Stripe Connect OAuth onboarding and initializes payments with Stripe-Account header', function (): void {
    Http::preventStrayRequests();
    Http::fake([
        'https://connect.stripe.com/oauth/token' => Http::response([
            'stripe_user_id' => 'acct_1ConnectedHotel',
            'access_token' => 'sk_connect_access_1',
            'refresh_token' => 'rt_connect_1',
            'stripe_publishable_key' => 'pk_test_connect_1',
        ]),
        'https://api.stripe.com/v1/checkout/sessions' => Http::response([
            'id' => 'cs_test_connect_1',
            'url' => 'https://checkout.stripe.com/c/pay/cs_test_connect_1',
        ]),
    ]);

    Config::set('services.stripe.client_id', 'ca_test_platform');
    Config::set('services.stripe.secret_key', 'sk_test_platform');
    Config::set('services.stripe.application_fee_bps', 100);

    $permission = Permission::firstOrCreate(['name' => 'branches.manage', 'guard_name' => 'web']);
    $role = Role::firstOrCreate(['name' => 'Global Admin', 'guard_name' => 'web']);
    $role->givePermissionTo($permission);

    $branch = Branch::factory()->create();
    $user = User::factory()->create(['branch_id' => $branch->id]);
    $user->assignRole($role);
    $user->branches()->attach($branch->id, ['is_default' => true]);

    $redirect = $this->actingAs($user)
        ->get('/settings/payment-connections/oauth/stripe/redirect?mode=test&checkout_mode=hosted_redirect')
        ->assertRedirect();

    $location = (string) $redirect->headers->get('Location');
    parse_str((string) parse_url($location, PHP_URL_QUERY), $query);
    $state = $query['state'] ?? null;

    expect($state)->toBeString()->not->toBeEmpty()
        ->and(Cache::has("payment_oauth_state:{$state}"))->toBeTrue();

    $this->actingAs($user)
        ->get("/settings/payment-connections/oauth/stripe/callback?state={$state}&code=ac_test_code")
        ->assertRedirect('/settings/payment-connections');

    $connection = PaymentConnection::query()
        ->where('branch_id', $branch->id)
        ->where('provider', 'stripe')
        ->where('auth_mode', 'oauth')
        ->first();

    expect($connection)->not->toBeNull()
        ->and($connection->connected_account_id)->toBe('acct_1ConnectedHotel')
        ->and($connection->public_key)->toBe('pk_test_connect_1');

    $result = app(PaymentService::class)->forConnection($connection)->driver()->initialize(10000, 'USD', 'guest@example.test', []);
    expect($result['authorization_url'])->toBe('https://checkout.stripe.com/c/pay/cs_test_connect_1');

    Http::assertSent(fn ($req) => str_contains($req->url(), 'checkout/sessions')
        && $req->hasHeader('Stripe-Account', 'acct_1ConnectedHotel')
        && ($req['payment_intent_data']['application_fee_amount'] ?? null) === 100);
});
