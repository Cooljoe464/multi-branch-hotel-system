<?php

namespace App\Http\Middleware;

use App\Http\Controllers\PlatformSupportController;
use App\Services\Platform\SupportAccessService;
use App\Support\TenantDatabaseContext;
use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Activates a time-boxed, audited tenant context when a platform support
 * agent has entered an active SupportAccessSession, and shares the banner
 * state with Inertia.
 */
class ResolveSupportSession
{
    public function __construct(private readonly SupportAccessService $supportAccess) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $sessionId = $request->hasSession()
            ? $request->session()->get(PlatformSupportController::SESSION_KEY)
            : null;

        if ($user === null || ! is_numeric($sessionId)) {
            return $this->ensureResponse($next($request));
        }

        $session = $this->supportAccess->activeById((int) $sessionId, $user);

        if ($session === null) {
            $request->session()->forget(PlatformSupportController::SESSION_KEY);

            return $this->ensureResponse($next($request));
        }

        Inertia::share('supportSession', [
            'id' => $session->id,
            'tenant_id' => $session->tenant_id,
            'scope' => $session->scope,
            'reason_code' => $session->reason_code,
            'expires_at' => $session->expires_at?->toIso8601String(),
            'impersonated_user_id' => $session->impersonated_user_id,
        ]);

        if (! $request->isMethod('GET') && ! $request->routeIs('platform.support.access.exit')) {
            $this->supportAccess->logSessionAction($session, $user, 'session.action', $request->path());
        }

        return $this->ensureResponse(
            app(TenantDatabaseContext::class)->run(
                $user->id,
                $session->tenant_id,
                fn () => $next($request),
                actorType: 'platform_support',
            )
        );
    }

    private function ensureResponse(mixed $response): Response
    {
        if (! $response instanceof Response) {
            abort(500);
        }

        return $response;
    }
}
