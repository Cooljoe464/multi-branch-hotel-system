<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Restricts platform-wide settings (branding, marketing, currency, WhatsApp)
 * to the platform owner. A tenant-level `branches.manage` permission must not
 * be enough to change settings shared by every tenant.
 */
class EnsurePlatformOwner
{
    /** @param Closure(Request): (Response) $next */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        abort_unless(
            $user !== null && ($user->is_global_admin === true || $user->hasRole('Global Admin')),
            403,
        );

        return $next($request);
    }
}
