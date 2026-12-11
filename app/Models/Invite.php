<?php

namespace App\Models;

use Database\Factories\InviteFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * An invite that grants access to the platform. Invites are issued by a
 * platform owner for a single email address (optionally scoped to a branch)
 * and only accepted through the invite-gated registration flow.
 *
 * @property int $id
 * @property string $token
 * @property string $email
 * @property int|null $tenant_id
 * @property int|null $branch_id
 * @property int|null $invited_by
 * @property string|null $role
 * @property string $status
 * @property Carbon|null $expires_at
 * @property Carbon|null $accepted_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read User|null $invitedBy
 * @property-read Tenant|null $tenant
 * @property-read Branch|null $branch
 */
#[Fillable(['token', 'email', 'tenant_id', 'branch_id', 'invited_by', 'role', 'status', 'expires_at', 'accepted_at'])]
class Invite extends Model
{
    /** @use HasFactory<InviteFactory> */
    use HasFactory;

    public const STATUS_PENDING = 'pending';

    public const STATUS_ACCEPTED = 'accepted';

    public const STATUS_REVOKED = 'revoked';

    public const STATUS_EXPIRED = 'expired';

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'accepted_at' => 'datetime',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function invitedBy(): BelongsTo
    {
        return $this->belongsTo(User::class);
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
        return $this->status === self::STATUS_PENDING;
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    public function isAcceptable(): bool
    {
        return $this->isPending() && ! $this->isExpired();
    }

    public function accept(): void
    {
        if (! $this->isAcceptable()) {
            return;
        }

        $this->status = self::STATUS_ACCEPTED;
        $this->accepted_at = Carbon::instance(now());
        $this->save();
    }
}
