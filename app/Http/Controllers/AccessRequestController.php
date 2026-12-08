<?php

namespace App\Http\Controllers;

use App\Enums\RoleScope;
use App\Models\Branch;
use App\Models\Invite;
use App\Models\User;
use App\Services\Navigation\NavigationBuilder;
use App\Services\UserAdministrationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Fortify\Contracts\CreatesNewUsers;
use Spatie\Permission\Models\Role;

/**
 * Invite-gated access requests: the public replacement for the self-service
 * registration flow. A valid, unexpired invite token is required to create an
 * account; the account is created pre-verified and tenant provisioning only
 * happens once the platform owner approves the resulting application.
 */
class AccessRequestController extends Controller
{
    public function show(Request $request): Response
    {
        $invite = $this->findInvite($token = $request->query('invite'));

        $error = null;

        if ($invite === null) {
            $error = 'An invitation is required to create an account. Ask the property owner for an invite link.';
        } elseif (! $invite->isAcceptable()) {
            $error = 'This invitation has expired or been revoked.';
        }

        return Inertia::render('auth/InviteAccept', [
            'invite' => $error === null && $invite instanceof Invite ? $this->invitePayload($invite) : null,
            'error' => $error,
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $invite = $this->findInvite($token = $request->input('invite'));

        if ($invite === null) {
            Inertia::flash('toast', ['type' => 'error', 'message' => 'An invitation is required to create an account. Ask the property owner for an invitation link.']);

            return redirect()->route('login');
        }

        if (! $invite->isAcceptable()) {
            Inertia::flash('toast', ['type' => 'error', 'message' => 'This invitation has expired or been revoked.']);

            return redirect()->route('login');
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique(User::class)],
            'password' => ['required', 'string', Password::default(), 'confirmed'],
        ]);

        if (strcasecmp((string) $validated['email'], $invite->email) !== 0) {
            return back()->withErrors(['email' => 'This invitation was issued to '.$invite->email.'.']);
        }

        /** @var User $user */
        $user = app(CreatesNewUsers::class)->create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => $validated['password'],
            'password_confirmation' => $validated['password'],
        ]);

        $branch = $invite->branch;

        if ($branch instanceof Branch) {
            $user->branch_id = $branch->id;
            $user->save();
        }

        $user->refresh();
        $user->applyScopedRoles($branch?->tenant_id, $branch?->id);

        // The invited user's scoped role (from the invite) is applied so the
        // account lands with the intended workspace instead of an empty set.
        // Re-validate here: an invite minted before a policy change must not
        // be able to grant a global role at acceptance time.
        if ($invite->branch instanceof Branch) {
            $roleName = (string) ($invite->role ?? 'Front Desk');
            $role = Role::query()->where('name', $roleName)->first();

            // A role row that no longer exists cannot grant anything; the
            // invite was minted before the role was removed, so acceptance
            // must not fail on it.
            if ($role !== null) {
                $rawScope = $role->getAttribute('scope_type');
                $roleTenantId = $role->getAttribute('tenant_id');

                abort_if(
                    $rawScope === RoleScope::Global->value
                    || $role->name === 'Global Admin'
                    || ($roleTenantId !== null && (int) $roleTenantId !== (int) $invite->branch->tenant_id),
                    403,
                    'This invitation grants a role that is no longer available.',
                );

                app(UserAdministrationService::class)->syncUserRoleAssignments(
                    $user,
                    [$role->name],
                    [$invite->branch->id],
                    [
                        [
                            'role' => $role->name,
                            'scope_type' => RoleScope::Branch->value,
                            'tenant_id' => $invite->branch->tenant_id,
                            'branch_id' => $invite->branch->id,
                        ],
                    ],
                );
            }
        }

        // Invited accounts skip the email verification round-trip; provisioning
        // (tenant, subscription, trial) happens once the platform owner approves.
        $user->forceFill(['email_verified_at' => now()])->save();
        $invite->accept();

        Auth::login($user);

        if ($request->hasSession()) {
            $request->session()->regenerate();
        }

        return redirect()->intended(app(NavigationBuilder::class)->homeFor($user));
    }

    private function findInvite(?string $token): ?Invite
    {
        if ($token === null || $token === '') {
            return null;
        }

        $connection = DB::connection();

        // Invite acceptance runs before any tenant context exists. The token
        // itself authorises the row through the invites token-lookup policy, so
        // the lookup must run inside a transaction that carries the token setting.
        if ($connection->getDriverName() === 'pgsql') {
            return DB::transaction(function () use ($connection, $token): ?Invite {
                $connection->select("select set_config('app.invite_token', ?, true)", [$token]);

                return Invite::query()->where('token', $token)->first();
            });
        }

        return Invite::query()->where('token', $token)->first();
    }

    /**
     * @return array{token: string, email: string, branch: string|null, role: string|null, status: string, expires_at: string|null}
     */
    private function invitePayload(Invite $invite): array
    {
        return [
            'token' => $invite->token,
            'email' => $invite->email,
            'branch' => $invite->branch?->name ?? null,
            'role' => $invite->role,
            'status' => $invite->status,
            'expires_at' => $invite->expires_at?->toIso8601String(),
        ];
    }
}
