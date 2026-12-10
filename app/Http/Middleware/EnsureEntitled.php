<?php

namespace App\Http\Middleware;

use App\Models\Addon;
use App\Models\AddonFeature;
use App\Models\Branch;
use App\Services\EntitlementService;
use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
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
            $addonKey = $this->addonKeyFor($key);

            if ($request->expectsJson()) {
                return response()->json([
                    'message' => $message,
                    'entitlement' => $key,
                    'upgrade_url' => $addonKey === null ? null : route('billing.index', ['addon' => $addonKey]),
                ], 403);
            }

            // Send a tenant that can manage billing to the add-on catalogue
            // instead of a dead end; everyone else keeps the plain 403.
            if ($addonKey !== null && $branch instanceof Branch && $request->user()?->can('billing.view') === true) {
                Inertia::flash('toast', ['type' => 'error', 'message' => $message]);

                return redirect()->route('billing.index', ['addon' => $addonKey]);
            }

            abort(403, $message);
        }

        return $next($request);
    }

    private function addonKeyFor(string $entitlementKey): ?string
    {
        $key = Addon::query()
            ->where('is_active', true)
            ->whereIn('id', AddonFeature::query()
                ->where('entitlement_key', $entitlementKey)
                ->select('addon_id'))
            ->orderBy('sort_order')
            ->value('key');

        return is_string($key) ? $key : null;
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
