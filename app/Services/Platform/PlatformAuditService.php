<?php

namespace App\Services\Platform;

use App\Models\PlatformAuditEvent;
use Illuminate\Support\Collection;

/**
 * Read-only access to the immutable platform audit trail, optionally
 * narrowed by tenant and action. Events are append-only; this service only
 * ever queries them.
 */
class PlatformAuditService
{
    /**
     * @return Collection<int, PlatformAuditEvent>
     */
    public function events(?int $tenantId = null, ?string $action = null, ?string $area = null, int $limit = 100): Collection
    {
        return PlatformAuditEvent::query()
            ->with(['user', 'tenant'])
            ->when($tenantId !== null, fn ($query) => $query->where('tenant_id', $tenantId))
            ->when($action !== null, fn ($query) => $query->where('action', $action))
            ->when($area !== null, fn ($query) => $query->where('area', $area))
            ->orderByDesc('id')
            ->limit($limit)
            ->get();
    }
}
