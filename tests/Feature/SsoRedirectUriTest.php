<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SsoRedirectUriTest extends TestCase
{
    use RefreshDatabase;

    public function test_redirect_uri_ignores_a_forged_host_header(): void
    {
        config([
            'app.url' => 'https://hotel.example',
            'sso.providers.google' => [
                'issuer' => 'https://accounts.google.com',
                'client_id' => 'test-client-id',
                'client_secret' => 'test-client-secret',
                'tenant' => null,
            ],
        ]);

        Http::fake([
            'accounts.google.com/.well-known/openid-configuration' => Http::response([
                'authorization_endpoint' => 'https://accounts.google.com/o/oauth2/v2/auth',
                'token_endpoint' => 'https://oauth2.googleapis.com/token',
                'userinfo_endpoint' => 'https://openidconnect.googleapis.com/v1/userinfo',
            ]),
        ]);

        $branch = Branch::factory()->create();
        $user = User::factory()->create(['branch_id' => $branch->id]);

        $response = $this->actingAs($user)
            ->withServerVariables(['HTTP_HOST' => 'evil.example'])
            ->get('/sso/google/authorize');

        $response->assertRedirect();

        $location = (string) $response->headers->get('Location');

        expect($location)->toContain('redirect_uri='.urlencode('https://hotel.example/sso/google/callback'))
            ->and($location)->not->toContain('evil.example');
    }
}
