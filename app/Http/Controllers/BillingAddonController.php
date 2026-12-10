<?php

namespace App\Http\Controllers;

use App\Models\Addon;
use App\Models\Branch;
use App\Services\AddonSubscriptionService;
use App\Services\Platform\PlatformAuditLogger;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Tenant self-service add-on purchase and removal for the active branch.
 * Entitlements unlock immediately; the charge is prorated to the end of the
 * current billing period.
 */
class BillingAddonController extends Controller
{
    public function __construct(private readonly PlatformAuditLogger $audit) {}

    public function store(Request $request, Addon $addon, AddonSubscriptionService $addons): RedirectResponse
    {
        abort_unless((bool) config('billing.self_service'), 403, 'Self-service billing is disabled.');

        $branch = $this->branch($request);
        $user = $request->user();
        abort_unless($user !== null, 401);

        try {
            $result = $addons->purchase($branch, $addon, $user->id, 'Tenant self-service purchase');
        } catch (DomainException $exception) {
            return back()->withErrors(['addon' => $exception->getMessage()]);
        }

        $this->audit->record(
            $user,
            'billing',
            'addon.attach',
            'branch',
            $branch->id,
            $branch->tenant_id,
            'Tenant purchased add-on',
            null,
            ['addon_id' => $addon->id, 'price_minor' => $result['quote']['amount_minor']],
            ['invoice_id' => $result['invoice']?->id, 'prorated_days' => $result['quote']['days']],
            ipAddress: $request->ip(),
        );

        $message = $result['invoice'] === null
            ? $addon->name.' enabled. It will be billed on your next invoice.'
            : $addon->name.' enabled. A prorated invoice for '.$result['quote']['days'].' days was issued.';

        return back()->with('success', $message);
    }

    public function destroy(Request $request, Addon $addon, AddonSubscriptionService $addons): RedirectResponse
    {
        abort_unless((bool) config('billing.self_service'), 403, 'Self-service billing is disabled.');

        $branch = $this->branch($request);
        $user = $request->user();
        abort_unless($user !== null, 401);

        $addons->detach($branch, $addon);

        $this->audit->record(
            $user,
            'billing',
            'addon.detach',
            'branch',
            $branch->id,
            $branch->tenant_id,
            'Tenant removed add-on',
            null,
            ['addon_id' => $addon->id],
            ipAddress: $request->ip(),
        );

        return back()->with('success', $addon->name.' removed. The feature is no longer available on this property.');
    }

    private function branch(Request $request): Branch
    {
        $branch = $request->input('_branch');

        abort_unless($branch instanceof Branch, 404);

        return $branch;
    }
}
