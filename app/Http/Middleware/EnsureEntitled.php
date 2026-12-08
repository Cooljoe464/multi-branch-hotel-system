<?php

namespace App\Http\Middleware;

use App\Models\Branch;
use App\Services\EntitlementService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Blocks a route unless the current branch is entitled to every listed key.
 *
 * The branch comes from the route, SetBranchContext or the Sanctum branch
 * scope, so this must run after branch resolution. When no branch can be
 * resolved there is no property to bill, so the request passes.
 */
class EnsureEntitled
{
    public function __construct(private EntitlementService $entitlements) {}

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next, string ...$keys): Response
    {
        $branch = $this->resolveBranch($request);

        foreach ($keys as $key) {
            if ($this->entitlements->allowsForBranch($branch, $key)) {
                continue;
            }

            $message = "Your subscription does not include [{$key}].";

            if ($request->expectsJson()) {
                return response()->json(['message' => $message, 'entitlement' => $key], 403);
            }

            abort(403, $message);
        }

        return $next($request);
    }

    private function resolveBranch(Request $request): ?Branch
    {
        $branch = $request->route('branch');

        if (! $branch instanceof Branch) {
            $branch = $request->input('_branch');
        }

        if (! $branch instanceof Branch) {
            $branch = $request->attributes->get('branch');
        }

        return $branch instanceof Branch ? $branch : null;
    }
}
