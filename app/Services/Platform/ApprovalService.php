<?php

namespace App\Services\Platform;

use App\Models\ApprovalDecision;
use App\Models\ApprovalRequest;
use App\Models\User;
use Carbon\CarbonInterface;
use DomainException;
use Illuminate\Support\Carbon;

/**
 * Two-approver (four-eyes) workflow for privileged platform actions.
 * Requesters may not approve or reject their own requests, and pending
 * requests expire without executing.
 */
class ApprovalService
{
    /** @param array<string, mixed> $payload */
    public function create(
        string $action,
        array $payload,
        ?User $requester,
        ?int $tenantId = null,
        ?CarbonInterface $expiresAt = null,
    ): ApprovalRequest {
        return ApprovalRequest::create([
            'action' => $action,
            'payload' => $payload,
            'status' => ApprovalRequest::STATUS_PENDING,
            'requested_by' => $requester?->id,
            'tenant_id' => $tenantId,
            'expires_at' => $expiresAt,
        ]);
    }

    public function findOrFail(int $approvalRequestId): ApprovalRequest
    {
        return ApprovalRequest::query()->findOrFail($approvalRequestId);
    }

    public function approve(ApprovalRequest $approval, User $approver, ?string $note = null): ApprovalRequest
    {
        if ($approval->status !== ApprovalRequest::STATUS_PENDING) {
            throw new DomainException('Approval request is not pending.');
        }

        if ($approval->requested_by === $approver->id) {
            throw new DomainException('Requester cannot approve their own request.');
        }

        $approval->status = ApprovalRequest::STATUS_APPROVED;
        $approval->save();

        ApprovalDecision::create([
            'approval_request_id' => $approval->id,
            'approver_id' => $approver->id,
            'status' => ApprovalDecision::STATUS_APPROVED,
            'note' => $note,
        ]);

        return $approval->fresh();
    }

    public function reject(ApprovalRequest $approval, User $approver, ?string $note = null): ApprovalRequest
    {
        if ($approval->status !== ApprovalRequest::STATUS_PENDING) {
            throw new DomainException('Approval request is not pending.');
        }

        if ($approval->requested_by === $approver->id) {
            throw new DomainException('Requester cannot reject their own request.');
        }

        $approval->status = ApprovalRequest::STATUS_REJECTED;
        $approval->save();

        ApprovalDecision::create([
            'approval_request_id' => $approval->id,
            'approver_id' => $approver->id,
            'status' => ApprovalDecision::STATUS_REJECTED,
            'note' => $note,
        ]);

        return $approval->fresh();
    }

    /**
     * Approve every pending request that has reached its expiry, for the
     * sweep executed by the scheduler.
     *
     * @return int the number of requests that expired
     */
    public function expireDue(?CarbonInterface $now = null): int
    {
        $now ??= Carbon::now();

        return ApprovalRequest::query()
            ->where('status', ApprovalRequest::STATUS_PENDING)
            ->whereNotNull('expires_at')
            ->where('expires_at', '<', $now)
            ->update(['status' => ApprovalRequest::STATUS_REJECTED]);
    }
}
