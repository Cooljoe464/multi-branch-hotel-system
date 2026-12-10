<?php

namespace App\Models;

use App\Services\EntitlementService;
use Carbon\CarbonInterface;
use Database\Factories\SubscriptionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $tenant_id
 * @property int|null $branch_id
 * @property int $plan_id
 * @property int|null $plan_version_id
 * @property int|null $plan_price_id
 * @property int|null $scheduled_plan_id
 * @property int|null $scheduled_plan_version_id
 * @property int|null $scheduled_plan_price_id
 * @property Carbon|null $scheduled_change_at
 * @property string|null $external_subscription_id
 * @property string $billing_cycle
 * @property string $status
 * @property Carbon|null $trial_ends_at
 * @property Carbon|null $current_period_ends_at
 * @property Carbon|null $past_due_at
 * @property Carbon|null $grace_ends_at
 * @property Carbon|null $restricted_at
 * @property Carbon|null $cancelled_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Tenant $tenant
 * @property-read Plan $plan
 * @property-read PlanVersion|null $planVersion
 * @property-read PlanPrice|null $planPrice
 * @property-read Plan|null $scheduledPlan
 * @property-read PlanVersion|null $scheduledPlanVersion
 * @property-read PlanPrice|null $scheduledPlanPrice
 * @property-read Collection<int, SubscriptionItem> $items
 */
#[Fillable([
    'tenant_id', 'branch_id', 'plan_id', 'plan_version_id', 'plan_price_id',
    'scheduled_plan_id', 'scheduled_plan_version_id', 'scheduled_plan_price_id',
    'scheduled_change_at', 'external_subscription_id',
    'billing_cycle', 'status', 'trial_ends_at', 'current_period_ends_at',
    'past_due_at', 'grace_ends_at', 'restricted_at', 'cancelled_at',
])]
class Subscription extends Model
{
    /** @use HasFactory<SubscriptionFactory> */
    use HasFactory;

    public const STATUS_TRIALING = 'trialing';

    public const STATUS_ACTIVE = 'active';

    public const STATUS_PAST_DUE = 'past_due';

    public const STATUS_GRACE = 'grace';

    public const STATUS_RESTRICTED = 'restricted';

    public const STATUS_CANCELLED = 'cancelled';

    /**
     * States in which the tenant keeps full plan entitlements.
     *
     * @var list<string>
     */
    public const FULL_ACCESS_STATUSES = [
        self::STATUS_TRIALING,
        self::STATUS_ACTIVE,
        self::STATUS_PAST_DUE,
        self::STATUS_GRACE,
    ];

    protected static function booted(): void
    {
        $flush = static fn () => app(EntitlementService::class)->flush();

        static::saved($flush);
        static::deleted($flush);
    }

    protected function casts(): array
    {
        return [
            'trial_ends_at' => 'datetime',
            'current_period_ends_at' => 'datetime',
            'scheduled_change_at' => 'datetime',
            'past_due_at' => 'datetime',
            'grace_ends_at' => 'datetime',
            'restricted_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    public function hasFullAccess(): bool
    {
        return in_array($this->status, self::FULL_ACCESS_STATUSES, true);
    }

    /**
     * The last moment of the current billing period. Falls back to the end of
     * the current month when no period has been opened yet (fresh trials).
     */
    public function periodEndsAt(): CarbonInterface
    {
        return ($this->current_period_ends_at ?? now()->endOfMonth())->copy();
    }

    /**
     * The first day of the current billing period, derived from the period
     * end and the cycle so annual subscriptions do not look month-long.
     */
    public function periodStart(): CarbonInterface
    {
        $end = $this->periodEndsAt();

        $start = $this->billing_cycle === 'annual'
            ? $end->copy()->subMonthsNoOverflow(12)
            : $end->copy()->subMonthNoOverflow();

        return $start->addDay()->startOfDay();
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

    /** @return BelongsTo<Plan, $this> */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    /** @return BelongsTo<PlanVersion, $this> */
    public function planVersion(): BelongsTo
    {
        return $this->belongsTo(PlanVersion::class);
    }

    /** @return BelongsTo<PlanPrice, $this> */
    public function planPrice(): BelongsTo
    {
        return $this->belongsTo(PlanPrice::class);
    }

    /** @return BelongsTo<Plan, $this> */
    public function scheduledPlan(): BelongsTo
    {
        return $this->belongsTo(Plan::class, 'scheduled_plan_id');
    }

    /** @return BelongsTo<PlanVersion, $this> */
    public function scheduledPlanVersion(): BelongsTo
    {
        return $this->belongsTo(PlanVersion::class, 'scheduled_plan_version_id');
    }

    /** @return BelongsTo<PlanPrice, $this> */
    public function scheduledPlanPrice(): BelongsTo
    {
        return $this->belongsTo(PlanPrice::class, 'scheduled_plan_price_id');
    }

    /**
     * The billed or granted line items of this subscription: the base plan,
     * add-ons and metered bundles with their effective date windows.
     *
     * @return HasMany<SubscriptionItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(SubscriptionItem::class);
    }
}
