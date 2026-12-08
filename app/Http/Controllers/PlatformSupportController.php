<?php

namespace App\Http\Controllers;

use App\Models\SupportAccessSession;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Platform\SupportAccessService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Platform support access: time-boxed, audited support sessions that let a
 * support user operate inside a single tenant. Always recorded in the
 * immutable platform audit trail and tenant-visible activity log.
 */
class PlatformSupportController extends Controller
{
    public const SESSION_KEY = 'support_access_session_id';

    public function __construct(private readonly SupportAccessService $supportAccess) {}

    public function store(Request $request, Tenant $tenant): RedirectResponse
    {
        $this->ensureSupportManager($request);

        /** @var array{scope: string, reason: string, reason_code?: string|null, impersonated_user_id?: int|null, expires_at?: string|null} $validated */
        $validated = $request->validate([
            'scope' => ['required', 'string', Rule::in([SupportAccessService::SCOPE_READ, SupportAccessService::SCOPE_IMPERSONATE])],
            'reason_code' => ['required_if:scope,impersonate', 'nullable', 'string', 'max:64'],
            'reason' => ['required', 'string', 'max:255'],
            'impersonated_user_id' => ['nullable', 'integer', 'exists:users,id'],
            'expires_at' => ['nullable', 'date', 'after:now'],
        ]);

        if (isset($validated['impersonated_user_id'])) {
            $belongsToTenant = User::query()
                ->whereKey($validated['impersonated_user_id'])
                ->where('is_global_admin', false)
                ->whereHas('branches', fn ($query) => $query->where('branches.tenant_id', $tenant->id))
                ->exists();

            abort_unless($belongsToTenant, 422, 'Impersonated user must belong to the target tenant.');
        }

        /** @var User $actor */
        $actor = $request->user();

        $this->supportAccess->open(
            $actor,
            $tenant->id,
            $validated['scope'],
            $validated['reason'],
            $request->date('expires_at'),
            $validated['reason_code'] ?? null,
            $validated['impersonated_user_id'] ?? null,
            $request->ip(),
        );

        return back()->with('success', 'Support access opened.');
    }

    public function enter(Request $request, SupportAccessSession $session): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor !== null && ($actor->can('platform.support.impersonate') || $actor->can('platform.support.manage')), 403);

        $active = $this->supportAccess->activeById($session->id, $actor);
        abort_if($active === null, 403, 'Support access session is not active or does not belong to you.');

        $request->session()->put(self::SESSION_KEY, $active->id);
        $this->supportAccess->logSessionAction($active, $actor, 'impersonation.entered', $request->path());

        return redirect()->route('dashboard');
    }

    public function exit(Request $request): RedirectResponse
    {
        $actor = $request->user();
        $sessionId = $request->session()->pull(self::SESSION_KEY);

        if ($actor !== null && is_numeric($sessionId)) {
            $session = SupportAccessSession::query()->find((int) $sessionId);
            if ($session !== null) {
                $this->supportAccess->logSessionAction($session, $actor, 'impersonation.exited', $request->path());
            }
        }

        return redirect()->route('platform.dashboard');
    }

    public function destroy(Request $request, SupportAccessSession $session): RedirectResponse
    {
        $this->ensureSupportManager($request);

        $this->supportAccess->revoke($session);

        return back()->with('success', 'Support access revoked.');
    }

    private function ensureSupportManager(Request $request): void
    {
        abort_unless($request->user()?->can('platform.support.manage') === true, 403);
    }
}
