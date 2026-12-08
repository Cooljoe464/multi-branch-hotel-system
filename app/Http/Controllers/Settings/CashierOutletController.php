<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Outlet;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class CashierOutletController extends Controller
{
    /**
     * Show the cashier outlet assignments page.
     */
    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user !== null, 401);

        $branchId = $this->resolveBranchId($request, $user);

        $cashiers = User::whereHas('roles', fn ($q) => $q->where('name', 'Cashier'))
            ->forBranch($branchId)
            ->with('posOutlets')
            ->get()
            ->map(fn ($cashier) => [
                'id' => $cashier->id,
                'name' => $cashier->name,
                'email' => $cashier->email,
                'outlet_ids' => $cashier->posOutlets->pluck('id')->map(fn ($id) => (int) $id)->values()->all(),
            ]);

        $outlets = Outlet::forBranch($branchId)
            ->active()
            ->get()
            ->map(fn ($outlet) => [
                'id' => $outlet->id,
                'name' => $outlet->name,
                'code' => $outlet->code,
                'type' => $outlet->type,
            ]);

        return Inertia::render('settings/CashierOutlets', [
            'cashiers' => $cashiers,
            'outlets' => $outlets,
        ]);
    }

    /**
     * Update outlet assignments for a cashier.
     */
    public function update(Request $request, User $cashier): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor !== null, 401);

        $branchId = $this->resolveBranchId($request, $actor);

        abort_unless((int) $cashier->branch_id === $branchId, 403);

        $validated = $request->validate([
            'outlet_ids' => ['present', 'array'],
            'outlet_ids.*' => [
                'integer',
                Rule::exists('outlets', 'id')->where('branch_id', $branchId),
            ],
        ]);

        $outletIds = array_values(array_unique(array_map('intval', $validated['outlet_ids'])));

        $cashier->posOutlets()->sync($outletIds);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Cashier outlet access updated.']);

        return to_route('settings.cashier-outlets.index');
    }

    private function resolveBranchId(Request $request, User $user): int
    {
        $branch = $request->get('_branch');

        if ($branch instanceof Branch) {
            return $branch->id;
        }

        return (int) $user->branch_id;
    }
}
