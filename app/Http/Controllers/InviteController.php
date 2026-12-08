<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Invite;
use App\Models\Tenant;
use App\Notifications\InviteSent;
use App\Services\Platform\PlatformAuditLogger;
use App\Services\UserAdministrationService;
use App\Support\TenantDatabaseContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Platform owner surface for invite issuance: create, list and revoke the
 * access invites sent to prospective property users during onboarding.
 */
class InviteController extends Controller
{
    public function __construct(private readonly PlatformAuditLogger $audit) {}

    public function index(Request $request, Tenant $tenant): Response
    {
        $this->ensureInviteManager($request);

        return $this->withinTenant($request, $tenant, function () use ($tenant): Response {
            $invites = Invite::query()
                ->where('tenant_id', $tenant->id)
                ->with(['branch', 'invitedBy'])
                ->orderByDesc('created_at')
                ->get();

            return Inertia::render('platform/Invites', [
                'invites' => $invites->map(fn (Invite $invite): array => $this->invitePayload($invite))->values()->all(),
                'tenant' => [
                    'id' => $tenant->id,
                    'name' => $tenant->name,
                ],
            ]);
        });
    }

    public function store(Request $request, Tenant $tenant): RedirectResponse
    {
        $this->ensureInviteManager($request);

        $actor = $request->user();
        $assignableRoles = $actor === null
            ? []
            : app(UserAdministrationService::class)->assignableRoleNames($actor)->all();

        $validated = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'role' => ['nullable', 'string', 'max:255', Rule::in($assignableRoles)],
            'expires_at' => ['nullable', 'date', 'after:now'],
        ]);

        $branchId = $validated['branch_id'] ?? null;

        if ($branchId !== null && ! Branch::query()->where('id', $branchId)->where('tenant_id', $tenant->id)->exists()) {
            return back()->withErrors(['branch_id' => 'The selected branch does not belong to this tenant.']);
        }

        return $this->withinTenant($request, $tenant, function () use ($request, $tenant, $validated, $branchId): RedirectResponse {
            $invite = Invite::create([
                'token' => (string) Str::uuid(),
                'email' => $validated['email'],
                'tenant_id' => $tenant->id,
                'branch_id' => $branchId,
                'invited_by' => $request->user()?->id,
                'role' => $validated['role'],
                'status' => 'pending',
                'expires_at' => isset($validated['expires_at']) ? $validated['expires_at'] : now()->addDays(7),
            ]);

            $this->audit->record(
                actor: $request->user(),
                area: 'invites',
                action: 'created',
                subjectId: $invite->id,
                tenantId: $tenant->id,
                metadata: ['invite_id' => $invite->id, 'email' => $invite->email, 'branch_id' => $invite->branch_id],
            );

            Notification::route('mail', $invite->email)->notify(new InviteSent($invite));

            return back()->with('success', 'Invite sent.');
        });
    }

    public function destroy(Request $request, Tenant $tenant, int $invite): RedirectResponse
    {
        $this->ensureInviteManager($request);

        return $this->withinTenant($request, $tenant, function () use ($request, $tenant, $invite): RedirectResponse {
            $record = Invite::query()
                ->whereKey($invite)
                ->where(fn ($query) => $query->where('tenant_id', $tenant->id)->orWhereNull('tenant_id'))
                ->firstOrFail();

            if ($record->branch_id !== null && ! Branch::query()->where('id', $record->branch_id)->where('tenant_id', $tenant->id)->exists()) {
                abort(404);
            }

            $record->status = 'revoked';
            $record->save();

            $this->audit->record(
                actor: $request->user(),
                area: 'invites',
                action: 'revoked',
                subjectId: $record->id,
                tenantId: $tenant->id,
                metadata: ['invite_id' => $record->id, 'email' => $record->email],
            );

            return back()->with('success', 'Invite revoked.');
        });
    }

    /**
     * Platform managers act on behalf of one tenant: scope the database
     * context so row-level security exposes only that tenant's invites.
     */
    private function withinTenant(Request $request, Tenant $tenant, callable $callback): mixed
    {
        return app(TenantDatabaseContext::class)->run(
            $request->user()?->id,
            $tenant->id,
            $callback,
            isGlobalAdmin: (bool) $request->user()?->is_global_admin,
        );
    }

    private function ensureInviteManager(Request $request): void
    {
        abort_unless($request->user()?->can('platform.onboarding.manage') === true, 403);
    }

    /**
     * @return array{id: int, token: string, email: string, branch: string|null, role: string|null, status: string, expires_at: string|null}
     */
    private function invitePayload(Invite $invite): array
    {
        return [
            'id' => $invite->id,
            'token' => $invite->token,
            'email' => $invite->email,
            'branch' => $invite->branch?->name ?? null,
            'role' => $invite->role,
            'status' => $invite->status,
            'expires_at' => $invite->expires_at?->toIso8601String(),
        ];
    }
}
