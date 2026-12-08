<?php

namespace App\Http\Middleware;

use App\Models\ApiConsumer;
use App\Models\User;
use App\Support\TenantDatabaseContext;
use Closure;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

class SetSanctumActorContext
{
    public function handle(Request $request, Closure $next): Response
    {
        $plainTextToken = $request->bearerToken();

        if (! is_string($plainTextToken) || $plainTextToken === '') {
            return $this->next($request, $next);
        }

        $accessToken = PersonalAccessToken::findToken($plainTextToken);

        if (! $accessToken) {
            return $this->next($request, $next);
        }

        $tokenableType = (string) $accessToken->tokenable_type;
        $tokenableClass = Relation::getMorphedModel($tokenableType) ?? $tokenableType;
        $actorType = match ($tokenableClass) {
            ApiConsumer::class => 'api_consumer',
            User::class => 'user',
            default => null,
        };
        $actorId = $accessToken->tokenable_id;

        if ($actorType === null || $actorId < 1) {
            return $this->next($request, $next);
        }

        $response = app(TenantDatabaseContext::class)->run(
            $actorId,
            null,
            function () use ($request, $next, $actorType, $actorId): Response {
                // A consumer acts inside the tenant that owns it; row-level
                // security reads that tenant, never the consumer's id as a user.
                if ($actorType === 'api_consumer') {
                    $tenantId = ApiConsumer::query()->whereKey($actorId)->value('tenant_id');

                    if (is_numeric($tenantId)) {
                        app(TenantDatabaseContext::class)->setTenantId((int) $tenantId);
                    }
                }

                return $this->next($request, $next);
            },
            actorType: $actorType,
        );

        if (! $response instanceof Response) {
            abort(500);
        }

        return $response;
    }

    private function next(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! $response instanceof Response) {
            abort(500);
        }

        return $response;
    }
}
