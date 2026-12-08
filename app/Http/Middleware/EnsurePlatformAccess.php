<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Platform console gate: the caller must hold a platform area permission
 * (for example platform.tenants.view or platform.catalog.manage). Platform
 * Head holders pass every area; tenant staff never reach these routes.
 */
class EnsurePlatformAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User) {
            abort(401, 'Unauthenticated.');
        }

        if ($user->is_global_admin === true) {
            return $next($request);
        }

        $ability = $this->abilityFor($request);

        if ($ability !== null && $user->can($ability)) {
            return $next($request);
        }

        abort(403, 'Platform access denied.');
    }

    /**
     * Derives the platform permission from the route name, for example
     * platform.tenants.index -> platform.tenants.view.
     */
    public function abilityFor(Request $request): ?string
    {
        $name = $request->route()?->getName();

        if ($name === null || ! str_starts_with($name, 'platform.')) {
            return 'platform.access.view';
        }

        $parts = explode('.', substr($name, strlen('platform.') + 1));
        $area = (string) ($parts[0] ?? 'access');
        $action = strtolower((string) array_pop($parts));

        $normalized = match ($action) {
            'index', 'show', 'view' => 'view',
            'create', 'store', 'update', 'edit', 'destroy', 'delete', 'manage' => 'manage',
            default => 'view',
        };

        if ($area === 'access') {
            return 'platform.access.'.$normalized;
        }

        return "platform.{$area}.{$normalized}";
    }
}
