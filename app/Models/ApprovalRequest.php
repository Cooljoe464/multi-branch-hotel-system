<?php

namespace App\Models;

use DomainException;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A pending two-approver (four-eyes) request for a privileged platform
 * action: tenant restriction/cancellation, entitlement override grant,
 * catalog publish, price change or credit/refund decision.
 *
 * @property int $id
 * @property string $action
 * @property array<string, mixed> $payload
 * @property string $status
 * @property int|null $requested_by
 * @property int|null $tenant_id
 * @property int|null $onboarding_application_id
 * @property Carbon|null $expires_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read User $requestedBy
 * @property-read Tenant|null $tenant
 * @property-read Collection<int, ApprovalDecision> $decisions
 */
#[Fillable(['action', 'payload', 'status', 'requested_by', 'tenant_id', 'onboarding_application_id', 'expires_at'])]
class ApprovalRequest extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REJECTED = 'rejected';

    public const STATUS_EXECUTED = 'executed';

    /** @return HasMany<ApprovalDecision, $this> */
    public function decisions(): HasMany
    {
        return $this->hasMany(ApprovalDecision::class);
    }

    /** @return BelongsTo<OnboardingApplication, $this> */
    public function onboardingApplication(): BelongsTo
    {
        return $this->belongsTo(OnboardingApplication::class);
    }

    /** @return BelongsTo<User, $this> */
    public function requestedBy(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }

    /**
     * Approve as $approver. A requester may not approve their own request;
     * that is enforced by ApprovalService before this is called.
     *
     * @throws DomainException
     */
    public function approve(User $approver, ?string $note = null): void
    {
        if ($this->status !== self::STATUS_PENDING) {
            throw new DomainException('Approval request is not pending.');
        }

        if ($this->requested_by === $approver->id) {
            throw new DomainException('Requester cannot approve their own request.');
        }

        $this->status = self::STATUS_APPROVED;
        $this->save();

        $this->decisions()->create([
            'approver_id' => $approver->id,
            'status' => self::STATUS_APPROVED,
            'note' => $note,
        ]);
    }

    public function reject(User $approver, ?string $note = null): void
    {
        if ($this->status !== self::STATUS_PENDING) {
            throw new DomainException('Approval request is not pending.');
        }

        if ($this->requested_by === $approver->id) {
            throw new DomainException('Requester cannot reject their own request.');
        }

        $this->status = self::STATUS_REJECTED;
        $this->save();

        $this->decisions()->create([
            'approver_id' => $approver->id,
            'status' => 'rejected',
            'note' => $note,
        ]);
    }

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'expires_at' => 'datetime',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }
}
