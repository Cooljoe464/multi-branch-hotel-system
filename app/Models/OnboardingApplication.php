<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A self-serve onboarding application submitted by a prospective property
 * owner before any platform account or tenant exists.
 *
 * The applicant receives a single-use tokenised link that opens the property
 * onboarding form; submission creates an approval request and provisioning
 * only happens once the platform owner approves.
 *
 * @property string $email
 * @property string $token_hash
 * @property Carbon|null $token_expires_at
 * @property string $status
 * @property string|null $hotel_name
 * @property string|null $branch_name
 * @property array<string, mixed>|null $details
 * @property array<string, mixed>|null $documents
 * @property int|null $tenant_id
 * @property int|null $branch_id
 * @property int|null $approval_request_id
 * @property Carbon|null $submitted_at
 * @property Carbon|null $decided_at
 * @property string|null $decision_note
 * @property string|null $ip_address
 * @property string|null $user_agent
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read ApprovalRequest|null $approvalRequest
 * @property-read Tenant|null $tenant
 * @property-read Branch|null $branch
 */
#[Fillable([
    'email',
    'token_hash',
    'token_expires_at',
    'status',
    'hotel_name',
    'branch_name',
    'details',
    'documents',
    'tenant_id',
    'branch_id',
    'approval_request_id',
    'submitted_at',
    'decided_at',
    'decision_note',
    'ip_address',
    'user_agent',
])]
class OnboardingApplication extends Model
{
    use HasFactory;

    public const STATUS_INVITED = 'invited';

    public const STATUS_SUBMITTED = 'submitted';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REJECTED = 'rejected';

    public const STATUS_EXPIRED = 'expired';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'token_expires_at' => 'datetime',
            'submitted_at' => 'datetime',
            'decided_at' => 'datetime',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<ApprovalRequest, $this> */
    public function approvalRequest(): BelongsTo
    {
        return $this->belongsTo(ApprovalRequest::class);
    }

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function isPending(): bool
    {
        return $this->status === self::STATUS_SUBMITTED;
    }

    public function isDecided(): bool
    {
        return in_array($this->status, [self::STATUS_APPROVED, self::STATUS_REJECTED], true);
    }

    public function isExpired(): bool
    {
        return $this->token_expires_at !== null && $this->token_expires_at->isPast();
    }
}
