<?php

namespace App\Models;

use Database\Factories\TenantFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $name
 * @property string|null $legal_name
 * @property string $slug
 * @property string|null $billing_email
 * @property string|null $country
 * @property array<string, mixed>|null $metadata
 * @property bool $portfolio_analytics_consent
 * @property string $status
 * @property string|null $status_reason
 * @property Carbon|null $suspended_at
 * @property Carbon|null $restricted_at
 * @property Carbon|null $cancelled_at
 * @property Carbon|null $deletion_requested_at
 * @property Carbon|null $export_window_ends_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Collection<int, Branch> $branches
 * @property-read Collection<int, Subscription> $subscriptions
 */
#[Fillable([
    'name', 'legal_name', 'slug', 'billing_email', 'country', 'metadata', 'portfolio_analytics_consent',
    'status', 'status_reason', 'suspended_at', 'restricted_at', 'cancelled_at', 'deletion_requested_at', 'export_window_ends_at',
])]
class Tenant extends Model
{
    /** @use HasFactory<TenantFactory> */
    use HasFactory;

    public const STATUS_ACTIVE = 'active';

    public const STATUS_TRIALING = 'trialing';

    public const STATUS_SUSPENDED = 'suspended';

    public const STATUS_RESTRICTED = 'restricted';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUS_PENDING = 'pending';

    public const STATUS_AWAITING_PAYMENT = 'awaiting_payment';

    /**
     * Lifecycle statuses from which no tenant session may operate. A tenant
     * in any of these states is hard-blocked until an approved lifecycle
     * transition (trial start, payment, suspension lift) clears the status.
     *
     * @var list<string>
     */
    public const BLOCKING_STATUSES = [
        self::STATUS_PENDING,
        self::STATUS_AWAITING_PAYMENT,
        self::STATUS_SUSPENDED,
        self::STATUS_RESTRICTED,
        self::STATUS_CANCELLED,
        self::STATUS_PENDING_DELETION,
    ];

    public const STATUS_PENDING_DELETION = 'pending_deletion';

    protected function casts(): array
    {
        return [
            'metadata' => 'array',
            'portfolio_analytics_consent' => 'boolean',
            'status' => 'string',
            'status_reason' => 'string',
            'suspended_at' => 'datetime',
            'restricted_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'deletion_requested_at' => 'datetime',
            'export_window_ends_at' => 'datetime',
        ];
    }

    /**
     * Every branch of the hotel has its own subscription. The hotel itself is
     * the billing entity that rolls the branches up, not the subscriber.
     *
     * @return HasMany<Subscription, $this>
     */
    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }

    /** @return HasMany<Branch, $this> */
    public function branches(): HasMany
    {
        return $this->hasMany(Branch::class);
    }

    /**
     * The branch that represents the hotel itself: the primary property, or
     * the oldest one when no branch has been marked primary.
     */
    public function primaryBranch(): ?Branch
    {
        return $this->branches()
            ->orderByDesc('is_primary')
            ->orderBy('id')
            ->first();
    }

    /**
     * The subscription shown for the hotel as a whole: its primary branch's
     * plan, falling back to a legacy subscription still held on the tenant.
     */
    public function currentSubscription(): ?Subscription
    {
        $branch = $this->primaryBranch();

        if ($branch !== null) {
            $subscription = $branch->subscription;

            if ($subscription !== null) {
                return $subscription;
            }
        }

        return $this->subscriptions()->whereNull('branch_id')->orderBy('id')->first();
    }
}
