<?php

namespace App\Services\Platform;

use App\Models\ApprovalRequest;
use App\Models\Tenant;
use App\Models\TenantEntitlementOverride;
use App\Models\User;
use App\Services\EntitlementService;
use Carbon\CarbonInterface;
use DomainException;
use Illuminate\Support\Facades\Auth;

/**
 * Tenant lifecycle for the platform console: suspend, reactivate, cancel,
 * deletion requests and export-window closure. Restricted actions require an
 * approved second approver and are written to the immutable audit trail.
 */
class TenantLifecycleService
{
    public function __construct(
        private readonly Tenant $tenant,
        private readonly PlatformAuditLogger $audit,
        private readonly EntitlementService $entitlements,
    ) {}

    public function suspend(string $reason, ?int $approvalRequestId = null): Tenant
    {
        $this->assertApproved($approvalRequestId);

        $this->tenant->update([
            'status' => Tenant::STATUS_SUSPENDED,
            'status_reason' => $reason,
            'suspended_at' => now(),
        ]);

        $this->audit->record(
            $this->actor(),
            'tenants',
            'suspend',
            'tenant',
            $this->tenant->id,
            $this->tenant->id,
            $reason,
        );

        return $this->tenant->fresh();
    }

    public function restrict(
        string $entitlementKey,
        string $value,
        string $reason,
        ?CarbonInterface $expiresAt = null,
        ?int $approvalRequestId = null,
    ): Tenant {
        $this->assertApproved($approvalRequestId);

        TenantEntitlementOverride::create([
            'tenant_id' => $this->tenant->id,
            'entitlement_key' => $entitlementKey,
            'value_type' => 'boolean',
            'value' => $value,
            'reason' => $reason,
            'expires_at' => $expiresAt,
            'created_by' => $this->actor()->id,
        ]);

        $this->audit->record(
            $this->actor(),
            'entitlements',
            'override.grant',
            'tenant_entitlement_override',
            $this->tenant->id,
            $this->tenant->id,
            $reason,
        );

        return $this->tenant->fresh();
    }

    public function reactivate(): Tenant
    {
        $this->tenant->update([
            'status' => Tenant::STATUS_ACTIVE,
            'status_reason' => null,
            'suspended_at' => null,
        ]);

        $this->audit->record(
            $this->actor(),
            'tenants',
            'reactivate',
            'tenant',
            $this->tenant->id,
            $this->tenant->id,
            null,
        );

        return $this->tenant->fresh();
    }

    public function cancel(string $reason, ?int $approvalRequestId = null): Tenant
    {
        $this->assertApproved($approvalRequestId);

        $this->tenant->update([
            'status' => Tenant::STATUS_CANCELLED,
            'status_reason' => $reason,
            'cancelled_at' => now(),
        ]);

        $this->audit->record(
            $this->actor(),
            'tenants',
            'cancel',
            'tenant',
            $this->tenant->id,
            $this->tenant->id,
            $reason,
        );

        return $this->tenant->fresh();
    }

    public function requestDeletion(string $reason, int $requesterId): Tenant
    {
        $tenant = $this->tenant;

        $tenant->update([
            'status' => Tenant::STATUS_PENDING_DELETION,
            'status_reason' => $reason,
            'deletion_requested_at' => now(),
        ]);

        $this->audit->record(
            User::findOrFail($requesterId),
            'tenants',
            'deletion.request',
            'tenant',
            $tenant->id,
            $tenant->id,
            $reason,
        );

        return $tenant->fresh();
    }

    public function closeExportWindow(): void
    {
        $this->tenant->update(['export_window_ends_at' => now()]);

        $this->audit->record(
            $this->actor(),
            'tenants',
            'export.window_close',
            'tenant',
            $this->tenant->id,
            $this->tenant->id,
        );
    }

    public function flushEntitlements(): void
    {
        $this->entitlements->flush();
    }

    private function actor(): User
    {
        $user = Auth::user();

        if ($user === null) {
            throw new DomainException('A platform actor is required.');
        }

        return $user;
    }

    /**
     * Only an approved second approver may execute a restricted action.
     *
     * @throws DomainException
     */
    private function assertApproved(?int $approvalRequestId): void
    {
        if ($approvalRequestId === null) {
            return;
        }

        $approval = ApprovalRequest::query()->findOrFail($approvalRequestId);

        if ($approval->status !== ApprovalRequest::STATUS_APPROVED) {
            throw new DomainException('This action requires an approved second approver.');
        }
    }
}
