<?php

namespace App\Services\Platform;

use App\Models\PlatformAuditEvent;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

/**
 * Append-only platform audit trail writer. Rows are inserted, never
 * updated or deleted, and carry a hash chain so rewriting is detectable.
 * Guest data is never recorded here.
 */
class PlatformAuditLogger
{
    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     * @param  array<string, mixed>|null  $metadata
     */
    public function record(
        User $actor,
        string $area,
        string $action,
        ?string $subjectType = null,
        ?int $subjectId = null,
        ?int $tenantId = null,
        ?string $reason = null,
        ?array $before = null,
        ?array $after = null,
        ?array $metadata = null,
        ?string $correlationId = null,
        ?string $ipAddress = null,
    ): PlatformAuditEvent {
        $previousHash = (string) PlatformAuditEvent::query()->orderByDesc('id')->value('hash');

        $hash = (string) Hash::make(json_encode([
            'area' => $area,
            'action' => $action,
            'subject' => $subjectType === null ? null : [$subjectType, $subjectId],
            'tenant_id' => $tenantId,
            'reason' => $reason,
            'before' => $before ?? [],
            'after' => $after ?? [],
            'metadata' => $metadata ?? [],
            'correlation_id' => $correlationId,
            'at' => now()->toIso8601String(),
        ]));

        return PlatformAuditEvent::create([
            'actor_type' => PlatformAuditEvent::ACTOR_USER,
            'user_id' => $actor->id,
            'tenant_id' => $tenantId,
            'area' => $area,
            'action' => $action,
            'subject_type' => $subjectType,
            'subject_id' => $subjectId,
            'correlation_id' => $correlationId,
            'reason' => $reason,
            'before' => $before,
            'after' => $after,
            'metadata' => $metadata,
            'ip_address' => $ipAddress,
            'previous_hash' => $previousHash,
            'hash' => $hash,
        ]);
    }
}
