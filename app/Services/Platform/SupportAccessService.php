<?php

namespace App\Services\Platform;

use App\Models\SupportAccessSession;
use App\Models\Tenant;
use App\Models\User;
use App\Support\TenantDatabaseContext;
use Carbon\CarbonInterface;
use Spatie\Activitylog\Models\Activity;

/**
 * Time-boxed support access for the platform console: a support user opens a
 * read-scoped session against one tenant, which is revoked or expires and is
 * always written to the immutable platform audit trail. The tenant also gets
 * its own record of the access in its tenant-scoped activity trail.
 */
class SupportAccessService
{
    public const SCOPE_READ = 'read';

    public const SCOPE_IMPERSONATE = 'impersonate';

    public const ACCESS_TTL_HOURS = 4;

    public const TENANT_LOG_NAME = 'platform_support';

    public function __construct(private readonly PlatformAuditLogger $audit) {}

    public function open(
        User $supportUser,
        int $tenantId,
        string $scope,
        string $reason,
        ?CarbonInterface $expiresAt = null,
        ?string $reasonCode = null,
        ?int $impersonatedUserId = null,
        ?string $ipAddress = null,
    ): ?SupportAccessSession {
        $tenant = Tenant::query()->find($tenantId);

        if ($tenant === null) {
            return null;
        }

        $session = SupportAccessSession::create([
            'support_user_id' => $supportUser->id,
            'tenant_id' => $tenant->id,
            'scope' => $scope,
            'reason_code' => $reasonCode,
            'reason_details' => $reason,
            'impersonated_user_id' => $impersonatedUserId,
            'ip_address' => $ipAddress,
            'status' => SupportAccessSession::STATUS_ACTIVE,
            'expires_at' => $expiresAt ?? now()->addHours(self::ACCESS_TTL_HOURS),
        ]);

        $this->audit->record(
            $supportUser,
            'support',
            'access.opened',
            'support_access_session',
            $session->id,
            $tenant->id,
            $reason,
            null,
            array_filter([
                'scope' => $scope,
                'reason_code' => $reasonCode,
                'impersonated_user_id' => $impersonatedUserId,
                'ip_address' => $ipAddress,
                'expires_at' => $session->expires_at?->toIso8601String(),
            ], fn (mixed $value): bool => $value !== null),
        );

        $this->recordTenantActivity($tenant->id, $supportUser, $session, 'opened', $reason, $scope, $reasonCode, $impersonatedUserId);

        return $session;
    }

    public function revoke(SupportAccessSession $session): SupportAccessSession
    {
        if ($session->status === SupportAccessSession::STATUS_REVOKED) {
            return $session;
        }

        $session->status = SupportAccessSession::STATUS_REVOKED;
        $session->save();

        $this->audit->record(
            $session->supportUser,
            'support',
            'access.revoked',
            'support_access_session',
            $session->id,
            $session->tenant_id,
            null,
            ['status' => $session->status],
        );

        $this->recordTenantActivity(
            $session->tenant_id,
            $session->supportUser,
            $session,
            'revoked',
            null,
            $session->scope,
        );

        $session->refresh();

        return $session;
    }

    public function activeFor(User $supportUser, int $tenantId): ?SupportAccessSession
    {
        return SupportAccessSession::query()
            ->where('support_user_id', $supportUser->id)
            ->where('tenant_id', $tenantId)
            ->where('status', SupportAccessSession::STATUS_ACTIVE)
            ->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>=', now()))
            ->orderByDesc('id')
            ->first();
    }

    public function activeById(int $sessionId, User $supportUser): ?SupportAccessSession
    {
        return SupportAccessSession::query()
            ->whereKey($sessionId)
            ->where('support_user_id', $supportUser->id)
            ->where('status', SupportAccessSession::STATUS_ACTIVE)
            ->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>=', now()))
            ->first();
    }

    public function logSessionAction(SupportAccessSession $session, User $supportUser, string $action, ?string $path = null): void
    {
        $this->audit->record(
            $supportUser,
            'support',
            $action,
            'support_access_session',
            $session->id,
            $session->tenant_id,
            $session->reason_details,
            null,
            array_filter([
                'scope' => $session->scope,
                'reason_code' => $session->reason_code,
                'impersonated_user_id' => $session->impersonated_user_id,
                'path' => $path,
            ], fn (mixed $value): bool => $value !== null),
        );

        $this->recordTenantActivity(
            $session->tenant_id,
            $supportUser,
            $session,
            $action,
            $session->reason_details,
            $session->scope,
            $session->reason_code,
            $session->impersonated_user_id,
        );
    }

    /**
     * Mirror the access event into the tenant's own activity trail so tenant
     * administrators see every time platform staff entered their account.
     */
    private function recordTenantActivity(
        int $tenantId,
        ?User $supportUser,
        SupportAccessSession $session,
        string $event,
        ?string $reason,
        ?string $scope,
        ?string $reasonCode = null,
        ?int $impersonatedUserId = null,
    ): void {
        app(TenantDatabaseContext::class)->run(
            $supportUser?->id,
            $tenantId,
            function () use ($tenantId, $supportUser, $session, $event, $reason, $scope, $reasonCode, $impersonatedUserId): void {
                (new Activity)->forceFill([
                    'log_name' => self::TENANT_LOG_NAME,
                    'description' => 'Platform support access '.$event,
                    'subject_type' => SupportAccessSession::class,
                    'subject_id' => $session->id,
                    'causer_type' => $supportUser === null ? null : User::class,
                    'causer_id' => $supportUser?->id,
                    'event' => $event,
                    'properties' => array_filter([
                        'scope' => $scope,
                        'reason_code' => $reasonCode,
                        'reason' => $reason,
                        'impersonated_user_id' => $impersonatedUserId,
                        'support_user_email' => $supportUser?->email,
                        'expires_at' => $session->expires_at?->toIso8601String(),
                    ], fn ($value): bool => $value !== null),
                    'tenant_id' => $tenantId,
                ])->save();
            },
            actorType: 'platform_support',
        );
    }
}
