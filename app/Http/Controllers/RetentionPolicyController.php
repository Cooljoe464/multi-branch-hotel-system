<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\RetentionPolicy;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class RetentionPolicyController extends Controller
{
    use Concerns\EnsuresBranchAccess;

    /**
     * Save the property's tenant override for one data class. The override
     * governs only that tenant's data; platform defaults are config-managed.
     */
    public function store(Request $request, Branch $branch): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user !== null, 401);

        $this->ensureBranchAccess($branch);

        if ($request->string('data_class')->value() === 'folio_lines') {
            return back()->withErrors(['data_class' => 'Folio lines are a legal hold and cannot be purged.']);
        }

        $request->validate([
            'data_class' => ['required', 'string', Rule::in(RetentionPolicy::TENANT_DATA_CLASSES)],
            'retain_days' => 'required|integer|min:1|max:36500',
            'action' => 'required|string|in:anonymize,purge',
        ]);

        $policy = RetentionPolicy::query()
            ->where('tenant_id', $branch->tenant_id)
            ->where('data_class', $request->string('data_class')->value())
            ->first() ?? (new RetentionPolicy)->forceFill([
                'tenant_id' => $branch->tenant_id,
                'data_class' => $request->string('data_class')->value(),
            ]);

        $policy->fill([
            'retain_days' => $request->integer('retain_days'),
            'action' => $request->string('action')->value(),
        ])->save();

        return $this->flashSuccess('Retention policy saved.');
    }
}
