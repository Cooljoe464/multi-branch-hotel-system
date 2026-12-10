<?php

namespace App\Services;

use App\Models\BillingInvoice;
use App\Models\Branch;
use App\Models\Plan;
use App\Models\PlanPrice;
use App\Models\PlanVersion;
use App\Models\Room;
use App\Models\Subscription;
use App\Models\SubscriptionItem;
use App\Models\Tenant;
use App\Services\Feature\PricingService as FeaturePricingService;
use Carbon\CarbonInterface;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * The platform's own subscription billing. Authoritative for what a tenant
 * owes; payment providers only confirm money received.
 */
class BillingService
{
    /**
     * Issue the invoice for the subscription's current billing period: the
     * calendar month for monthly plans, twelve months for annual plans. Safe
     * to retry: a second call for the same subscription and period returns the
     * invoice that already exists. A zero-priced (contract) plan is not billed.
     */
    public function generateInvoice(Subscription $subscription, CarbonInterface $periodStart): ?BillingInvoice
    {
        return DB::transaction(function () use ($subscription, $periodStart): ?BillingInvoice {
            $lockedSubscription = Subscription::query()
                ->with(['plan', 'planVersion', 'planPrice', 'tenant'])
                ->whereKey($subscription->id)
                ->lockForUpdate()
                ->firstOrFail();
            $plan = $lockedSubscription->plan;
            $resolvedPrice = $this->resolveBasePrice($lockedSubscription);

            if ($resolvedPrice['amount_minor'] === 0) {
                return null;
            }

            $isAnnual = $lockedSubscription->billing_cycle === 'annual';

            if ($isAnnual && $lockedSubscription->current_period_ends_at !== null && $lockedSubscription->current_period_ends_at->isFuture()) {
                // Bill the period that is already open.
                $periodStart = $lockedSubscription->periodStart();
                $periodEnd = $lockedSubscription->periodEndsAt()->endOfDay();
            } elseif ($isAnnual) {
                // No open period, or the last one has ended: open the next
                // twelve-month period, anchored to the day after the last one.
                $periodStart = $lockedSubscription->current_period_ends_at !== null
                    ? $lockedSubscription->current_period_ends_at->copy()->addDay()->startOfDay()
                    : $periodStart->copy()->startOfMonth();
                $periodEnd = $periodStart->copy()->addMonthsNoOverflow(12)->subDay()->endOfDay();
            } else {
                $periodStart = $periodStart->copy()->startOfMonth();
                $periodEnd = $periodStart->copy()->endOfMonth();
            }

            $existing = BillingInvoice::query()
                ->where('subscription_id', $lockedSubscription->id)
                ->where('number', $this->periodInvoiceNumber($lockedSubscription, $periodStart))
                ->first();

            if ($existing !== null) {
                return $existing;
            }

            $amounts = $this->computeAmounts($lockedSubscription, $periodStart);

            // Account credits (goodwill, overage rebates, plan-change excess)
            // reduce the invoice before VAT is computed.
            $tenant = $lockedSubscription->tenant;
            $creditApplied = 0;

            if ($tenant !== null && $amounts['subtotal_minor'] > 0) {
                $credits = app(CreditService::class);
                $creditApplied = min(
                    $amounts['subtotal_minor'],
                    $credits->available($tenant),
                );

                if ($creditApplied > 0) {
                    $creditApplied = $credits->consume($tenant, null, $creditApplied);
                }
            }

            $subtotal = $amounts['subtotal_minor'] - $creditApplied;
            $tax = intdiv($subtotal * config()->integer('billing.vat_basis_points') + 5000, 10000);
            $total = $subtotal + $tax;
            $issuedAt = now();

            $invoice = BillingInvoice::create([
                'tenant_id' => $lockedSubscription->tenant_id,
                'branch_id' => $lockedSubscription->branch_id,
                'subscription_id' => $lockedSubscription->id,
                'plan_version_id' => $resolvedPrice['plan_version_id'],
                'plan_price_id' => $resolvedPrice['plan_price_id'],
                'number' => $this->periodInvoiceNumber($lockedSubscription, $periodStart),
                'period_start' => $periodStart->toDateString(),
                'period_end' => $periodEnd->toDateString(),
                'currency' => $resolvedPrice['currency'],
                'subtotal_minor' => $subtotal,
                'tax_minor' => $tax,
                'total_minor' => $total,
                'status' => BillingInvoice::STATUS_ISSUED,
                'issued_at' => $issuedAt,
                'due_at' => $issuedAt->copy()->addDays(config()->integer('billing.invoice_due_days')),
            ]);

            $periodLabel = $isAnnual
                ? $periodStart->format('j M Y').' – '.$periodEnd->format('j M Y')
                : $periodStart->format('F Y');

            $invoice->lines()->create([
                'tenant_id' => $lockedSubscription->tenant_id,
                'branch_id' => $lockedSubscription->branch_id,
                'description' => $plan->name.' plan ('.$amounts['billing_cycle'].'), '.$periodLabel,
                'quantity' => 1,
                'unit_amount_minor' => $amounts['base_price_minor'],
                'amount_minor' => $amounts['base_price_minor'],
            ]);

            if ($creditApplied > 0) {
                $invoice->lines()->create([
                    'tenant_id' => $lockedSubscription->tenant_id,
                    'branch_id' => $lockedSubscription->branch_id,
                    'description' => 'Account credit',
                    'quantity' => 1,
                    'unit_amount_minor' => -$creditApplied,
                    'amount_minor' => -$creditApplied,
                ]);
            }

            if ($amounts['branch_count'] > 0 && $plan->per_branch_price_minor > 0) {
                $invoice->lines()->create([
                    'tenant_id' => $lockedSubscription->tenant_id,
                    'branch_id' => $lockedSubscription->branch_id,
                    'description' => 'Active branches ('.$amounts['branch_count'].')',
                    'quantity' => $amounts['branch_count'],
                    'unit_amount_minor' => $plan->per_branch_price_minor,
                    'amount_minor' => $amounts['branch_count'] * $plan->per_branch_price_minor,
                ]);
            }

            if ($amounts['room_count'] > 0 && $plan->per_room_price_minor > 0) {
                $invoice->lines()->create([
                    'tenant_id' => $lockedSubscription->tenant_id,
                    'branch_id' => $lockedSubscription->branch_id,
                    'description' => 'Active rooms ('.$amounts['room_count'].')',
                    'quantity' => $amounts['room_count'],
                    'unit_amount_minor' => $plan->per_room_price_minor,
                    'amount_minor' => $amounts['room_count'] * $plan->per_room_price_minor,
                ]);
            }

            foreach ($amounts['addons'] as $addonLine) {
                $invoice->lines()->create([
                    'tenant_id' => $lockedSubscription->tenant_id,
                    'branch_id' => $lockedSubscription->branch_id,
                    'description' => $addonLine['name'].' add-on',
                    'quantity' => 1,
                    'unit_amount_minor' => $addonLine['amount_minor'],
                    'amount_minor' => $addonLine['amount_minor'],
                ]);
            }

            if ($amounts['api_overage'] > 0) {
                $invoice->lines()->create([
                    'tenant_id' => $lockedSubscription->tenant_id,
                    'branch_id' => $lockedSubscription->branch_id,
                    'description' => 'API overage, '.$periodStart->format('F Y').' ('.$amounts['api_overage'].' calls)',
                    'quantity' => $amounts['api_overage'],
                    'unit_amount_minor' => $amounts['overage_rate_minor'],
                    'amount_minor' => $amounts['api_overage'] * $amounts['overage_rate_minor'],
                ]);
            }

            if ($amounts['sms_overage'] > 0) {
                $invoice->lines()->create([
                    'tenant_id' => $lockedSubscription->tenant_id,
                    'branch_id' => $lockedSubscription->branch_id,
                    'description' => 'Outbound SMS overage, '.$periodStart->format('F Y').' ('.$amounts['sms_overage'].' messages)',
                    'quantity' => $amounts['sms_overage'],
                    'unit_amount_minor' => $amounts['overage_rate_minor'],
                    'amount_minor' => $amounts['sms_overage'] * $amounts['overage_rate_minor'],
                ]);
            }

            if ($amounts['ai_overage'] > 0) {
                $invoice->lines()->create([
                    'tenant_id' => $lockedSubscription->tenant_id,
                    'branch_id' => $lockedSubscription->branch_id,
                    'description' => 'AI concierge conversation overage, '.$periodStart->format('F Y').' ('.$amounts['ai_overage'].' conversations)',
                    'quantity' => $amounts['ai_overage'],
                    'unit_amount_minor' => $amounts['overage_rate_minor'],
                    'amount_minor' => $amounts['ai_overage'] * $amounts['overage_rate_minor'],
                ]);
            }

            if ($total === 0) {
                $invoice->update([
                    'status' => BillingInvoice::STATUS_PAID,
                    'paid_at' => $issuedAt,
                    'payment_reference' => 'ACCOUNT-CREDIT',
                ]);

                $this->reactivate($invoice);
            }

            return $invoice;
        });
    }

    /**
     * A priced quote for the billing period starting at $periodStart: what
     * the tenant would owe right now, before an invoice is issued or a payment
     * is reconciled. Null for contract plans priced at zero.
     *
     * @return array{subtotal_minor: int, tax_minor: int, total_minor: int}|null
     */
    public function quote(Subscription $subscription, CarbonInterface $periodStart): ?array
    {
        $periodStart = $periodStart->copy()->startOfMonth();
        $resolved = $this->resolveBasePrice($subscription);

        if ($resolved['amount_minor'] === 0) {
            return null;
        }

        $amounts = $this->computeAmounts($subscription, $periodStart);

        return [
            'subtotal_minor' => $amounts['subtotal_minor'],
            'tax_minor' => $amounts['tax_minor'],
            'total_minor' => $amounts['total_minor'],
        ];
    }

    /**
     * The prorated charge for moving a subscription to a new plan partway
     * through a billing period: credits unused days on the current pinned price
     * and charges the remaining days on the target plan's active price.
     *
     * @return array{plan_key: string, currency: string, amount_minor: int, old_credit_minor: int, new_charge_minor: int, credit_excess_minor: int, tax_minor: int, total_minor: int, days: int, period_start: string, period_end: string}
     */
    public function quotePlanChange(
        Subscription $subscription,
        Plan $plan,
        CarbonInterface $periodStart,
        CarbonInterface $periodEnd,
        ?CarbonInterface $effectiveFrom = null,
        ?PlanPrice $targetPrice = null,
    ): array {
        $periodStart = $periodStart->copy()->startOfDay();
        $periodEnd = $periodEnd->copy()->startOfDay();
        $effectiveFrom = ($effectiveFrom ?? now())->copy()->startOfDay();
        if ($effectiveFrom->lt($periodStart)) {
            $effectiveFrom = $periodStart;
        }
        $daysInPeriod = max(1, (int) $periodStart->diffInDays($periodEnd, true) + 1);
        $daysCharged = $effectiveFrom->lte($periodEnd) ? (int) $periodEnd->diffInDays($effectiveFrom, true) + 1 : 0;

        $oldResolved = $this->resolveBasePrice($subscription);
        $oldAmount = $subscription->status === Subscription::STATUS_TRIALING ? 0 : $oldResolved['amount_minor'];
        $newAmount = $subscription->status === Subscription::STATUS_TRIALING
            ? 0
            : $this->resolveTargetPlanAmount($plan, $subscription->billing_cycle ?: 'monthly', $targetPrice);

        $oldCredit = (int) round($oldAmount * max(0, $daysCharged) / $daysInPeriod);
        $newCharge = (int) round($newAmount * max(0, $daysCharged) / $daysInPeriod);
        $amount = max(0, $newCharge - $oldCredit);
        $creditExcess = max(0, $oldCredit - $newCharge);
        $tax = intdiv($amount * config()->integer('billing.vat_basis_points') + 5000, 10000);

        return [
            'plan_key' => (string) $plan->key,
            'currency' => (string) ($targetPrice?->currency ?? $plan->currency),
            'amount_minor' => $amount,
            'old_credit_minor' => $oldCredit,
            'new_charge_minor' => $newCharge,
            'credit_excess_minor' => $creditExcess,
            'tax_minor' => $tax,
            'total_minor' => $amount + $tax,
            'days' => max(0, $daysCharged),
            'period_start' => $periodStart->toDateString(),
            'period_end' => $periodEnd->toDateString(),
        ];
    }

    /**
     * The prorated charge for adding an add-on partway through the current
     * billing period. Add-ons are free while the subscription is trialing:
     * the first paid period invoice then bills them in full.
     *
     * @return array{amount_minor: int, tax_minor: int, total_minor: int, days: int, days_in_period: int, period_start: string, period_end: string}
     */
    public function quoteAddonPurchase(
        Subscription $subscription,
        int $priceMinor,
        ?CarbonInterface $effectiveFrom = null,
    ): array {
        $periodStart = $subscription->periodStart()->copy()->startOfDay();
        $periodEnd = $subscription->periodEndsAt()->copy()->startOfDay();
        $effectiveFrom = ($effectiveFrom ?? now())->copy()->startOfDay();

        if ($effectiveFrom->lt($periodStart)) {
            $effectiveFrom = $periodStart;
        }

        $daysInPeriod = max(1, (int) $periodStart->diffInDays($periodEnd, true) + 1);
        $daysCharged = $effectiveFrom->lte($periodEnd)
            ? (int) $periodEnd->diffInDays($effectiveFrom, true) + 1
            : 0;

        $amount = $subscription->status === Subscription::STATUS_TRIALING
            ? 0
            : (int) round($priceMinor * max(0, $daysCharged) / $daysInPeriod);
        $tax = intdiv($amount * config()->integer('billing.vat_basis_points') + 5000, 10000);

        return [
            'amount_minor' => $amount,
            'tax_minor' => $tax,
            'total_minor' => $amount + $tax,
            'days' => max(0, $daysCharged),
            'days_in_period' => $daysInPeriod,
            'period_start' => now()->toDateString(),
            'period_end' => $periodEnd->toDateString(),
        ];
    }

    /**
     * Issue a one-off invoice for a prorated mid-period change (an add-on
     * purchase or a plan upgrade). Idempotent on the invoice number, so a
     * retried request cannot double-charge.
     *
     * @param  string  $suffix  e.g. "PLAN" or "ADDON-7"
     */
    public function generateProrationInvoice(
        Subscription $subscription,
        string $suffix,
        string $description,
        int $amountMinor,
        int $taxMinor,
        ?CarbonInterface $periodEnd = null,
    ): ?BillingInvoice {
        if ($amountMinor <= 0) {
            return null;
        }

        return DB::transaction(function () use ($subscription, $suffix, $description, $amountMinor, $taxMinor, $periodEnd): ?BillingInvoice {
            $lockedSubscription = Subscription::query()->whereKey($subscription->id)->lockForUpdate()->firstOrFail();

            $number = sprintf(
                '%s-%s-%d-%s',
                config()->string('billing.invoice_prefix'),
                now()->format('Ym'),
                $lockedSubscription->id,
                $suffix,
            );

            $existing = BillingInvoice::query()->where('number', $number)->first();

            if ($existing !== null) {
                return $existing;
            }

            $issuedAt = now();
            $periodEnd ??= $lockedSubscription->periodEndsAt();

            $invoice = BillingInvoice::create([
                'tenant_id' => $lockedSubscription->tenant_id,
                'branch_id' => $lockedSubscription->branch_id,
                'subscription_id' => $lockedSubscription->id,
                'plan_version_id' => $lockedSubscription->plan_version_id,
                'plan_price_id' => $lockedSubscription->plan_price_id,
                'number' => $number,
                'period_start' => $issuedAt->toDateString(),
                'period_end' => $periodEnd->toDateString(),
                'currency' => (string) ($this->resolveBasePrice($lockedSubscription)['currency']),
                'subtotal_minor' => $amountMinor,
                'tax_minor' => $taxMinor,
                'total_minor' => $amountMinor + $taxMinor,
                'status' => BillingInvoice::STATUS_ISSUED,
                'issued_at' => $issuedAt,
                'due_at' => $issuedAt->copy()->addDays(config()->integer('billing.invoice_due_days')),
            ]);

            $invoice->lines()->create([
                'tenant_id' => $lockedSubscription->tenant_id,
                'branch_id' => $lockedSubscription->branch_id,
                'description' => $description,
                'quantity' => 1,
                'unit_amount_minor' => $amountMinor,
                'amount_minor' => $amountMinor,
            ]);

            return $invoice;
        });
    }

    /**
     * Issue a one-time onboarding/setup fee invoice for a subscription when the
     * plan specifies a non-zero onboarding_fee_minor. Idempotent per subscription.
     */
    public function generateOnboardingInvoice(Subscription $subscription): ?BillingInvoice
    {
        return DB::transaction(function () use ($subscription): ?BillingInvoice {
            $lockedSubscription = Subscription::query()
                ->with('plan')
                ->whereKey($subscription->id)
                ->lockForUpdate()
                ->firstOrFail();
            $plan = $lockedSubscription->plan;

            if ($plan->onboarding_fee_minor <= 0) {
                return null;
            }

            $number = sprintf('%s-ONB-%d', config()->string('billing.invoice_prefix'), $lockedSubscription->id);
            $existing = BillingInvoice::query()->where('number', $number)->first();
            if ($existing !== null) {
                return $existing;
            }

            $subtotal = $plan->onboarding_fee_minor;
            $tax = intdiv($subtotal * config()->integer('billing.vat_basis_points') + 5000, 10000);
            $issuedAt = now();

            $invoice = BillingInvoice::create([
                'tenant_id' => $lockedSubscription->tenant_id,
                'branch_id' => $lockedSubscription->branch_id,
                'subscription_id' => $lockedSubscription->id,
                'number' => $number,
                'period_start' => $issuedAt->toDateString(),
                'period_end' => $issuedAt->toDateString(),
                'currency' => $plan->currency,
                'subtotal_minor' => $subtotal,
                'tax_minor' => $tax,
                'total_minor' => $subtotal + $tax,
                'status' => BillingInvoice::STATUS_ISSUED,
                'issued_at' => $issuedAt,
                'due_at' => $issuedAt->copy()->addDays(config()->integer('billing.invoice_due_days')),
            ]);

            $invoice->lines()->create([
                'tenant_id' => $lockedSubscription->tenant_id,
                'branch_id' => $lockedSubscription->branch_id,
                'description' => $plan->name.' onboarding & setup fee',
                'quantity' => 1,
                'unit_amount_minor' => $subtotal,
                'amount_minor' => $subtotal,
            ]);

            return $invoice;
        });
    }

    /**
     * @return array{subtotal_minor: int, tax_minor: int, total_minor: int, overage_rate_minor: int, api_overage: int, sms_overage: int, ai_overage: int, billing_cycle: string, base_price_minor: int, branch_count: int, room_count: int, addon_amount_minor: int, addons: array<int, array{name: string, amount_minor: int}>}
     */
    private function computeAmounts(Subscription $subscription, CarbonInterface $periodStart): array
    {
        $plan = $subscription->plan;
        $resolved = $this->resolveBasePrice($subscription);
        $cycle = $resolved['cycle'];

        if ($resolved['amount_minor'] === 0) {
            return [
                'subtotal_minor' => 0,
                'tax_minor' => 0,
                'total_minor' => 0,
                'overage_rate_minor' => max(0, config()->integer('billing.overage_rate_minor', 0)),
                'api_overage' => 0,
                'sms_overage' => 0,
                'ai_overage' => 0,
                'billing_cycle' => $cycle,
                'base_price_minor' => 0,
                'branch_count' => 0,
                'room_count' => 0,
                'addon_amount_minor' => 0,
                'addons' => [],
            ];
        }

        $basePrice = $resolved['amount_minor'];
        // A branch subscription already covers one property, so the legacy
        // per-branch charge only applies to tenant-level subscriptions.
        $branchCount = $subscription->branch_id === null && $plan->per_branch_price_minor > 0
            ? Branch::query()->where('tenant_id', $subscription->tenant_id)->where('is_active', true)->count()
            : 0;
        $roomCount = $plan->per_room_price_minor > 0
            ? Room::query()->whereHas('branch', fn ($q) => $q->where('tenant_id', $subscription->tenant_id))->count()
            : 0;
        $addons = $this->activeAddonLines($subscription);
        $addonAmount = array_sum(array_column($addons, 'amount_minor'));

        $usage = app(UsageMeterService::class)->monthlyApiCalls($subscription->tenant_id, $periodStart);
        $allowance = app(UsageMeterService::class)->monthlyAllowance($plan, $periodStart);
        $overage = app(UsageMeterService::class)->overageFor($plan, $usage, $allowance);
        $overageRate = max(0, config()->integer('billing.overage_rate_minor', 0));
        $overageAmount = $overage * $overageRate;

        $smsUsage = app(UsageMeterService::class)->monthlyOutboundSms($subscription->tenant_id, $periodStart);
        $smsAllowance = app(UsageMeterService::class)->meteredAllowance($plan, 'sms', $periodStart);
        $smsOverage = $smsAllowance > 0 ? max(0, $smsUsage - $smsAllowance) : 0;
        $smsAmount = $smsOverage * $overageRate;

        $aiUsage = app(UsageMeterService::class)->monthlyAiConversations($subscription->tenant_id, $periodStart);
        $aiAllowance = app(UsageMeterService::class)->meteredAllowance($plan, 'ai', $periodStart);
        $aiOverage = $aiAllowance > 0 ? max(0, $aiUsage - $aiAllowance) : 0;
        $aiAmount = $aiOverage * $overageRate;

        $subtotal = $basePrice
            + ($branchCount * $plan->per_branch_price_minor)
            + ($roomCount * $plan->per_room_price_minor)
            + $addonAmount
            + $overageAmount
            + $smsAmount
            + $aiAmount;
        $tax = intdiv($subtotal * config()->integer('billing.vat_basis_points') + 5000, 10000);

        return [
            'subtotal_minor' => $subtotal,
            'tax_minor' => $tax,
            'total_minor' => $subtotal + $tax,
            'overage_rate_minor' => $overageRate,
            'api_overage' => $overage,
            'sms_overage' => $smsOverage,
            'ai_overage' => $aiOverage,
            'billing_cycle' => $cycle,
            'base_price_minor' => $basePrice,
            'branch_count' => $branchCount,
            'room_count' => $roomCount,
            'addon_amount_minor' => $addonAmount,
            'addons' => $addons,
        ];
    }

    /**
     * One priced line per add-on, ignoring the zero-priced entitlement rows
     * that carry the same add-on id.
     *
     * @return array<int, array{name: string, amount_minor: int}>
     */
    private function activeAddonLines(Subscription $subscription): array
    {
        $items = SubscriptionItem::query()
            ->with('addon:id,name')
            ->where('subscription_id', $subscription->id)
            ->where('item_type', 'addon')
            ->where('status', 'active')
            ->whereNotNull('addon_id')
            ->where('price_minor', '>', 0)
            ->orderBy('id')
            ->get();

        $lines = [];

        foreach ($items as $item) {
            $name = $item->addon?->name ?? 'Add-on';
            $amount = $item->quantity * $item->price_minor;
            $existing = array_search($name, array_column($lines, 'name'), true);

            if ($existing !== false) {
                $lines[$existing]['amount_minor'] += $amount;

                continue;
            }

            $lines[] = ['name' => $name, 'amount_minor' => $amount];
        }

        return $lines;
    }

    /**
     * Record a confirmed payment. The amount and currency must match the
     * invoice exactly; a mismatch is rejected for manual review. Replaying the
     * same reference for the same invoice is a no-op.
     *
     * @throws DomainException
     */
    public function reconcilePayment(BillingInvoice $invoice, string $paymentReference, int $amountMinor, string $currency): BillingInvoice
    {
        return DB::transaction(function () use ($invoice, $paymentReference, $amountMinor, $currency): BillingInvoice {
            $locked = BillingInvoice::query()->whereKey($invoice->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === BillingInvoice::STATUS_PAID) {
                if ($locked->payment_reference === $paymentReference) {
                    return $locked;
                }

                throw new DomainException('Invoice is already paid with a different reference.');
            }

            if ($locked->status === BillingInvoice::STATUS_VOID) {
                throw new DomainException('A void invoice cannot be paid.');
            }

            if ($locked->status === BillingInvoice::STATUS_FROZEN) {
                throw new DomainException('A frozen invoice cannot be paid.');
            }

            if ($amountMinor !== $locked->total_minor || strtoupper($currency) !== $locked->currency) {
                throw new DomainException('Payment amount or currency does not match the invoice.');
            }

            $locked->update([
                'status' => BillingInvoice::STATUS_PAID,
                'paid_at' => now(),
                'payment_reference' => $paymentReference,
            ]);

            $this->reactivate($locked);

            return $locked;
        });
    }

    /**
     * Paying an invoice brings a delinquent subscription back to active and
     * extends the paid-through date. A cancelled subscription stays cancelled.
     */
    private function reactivate(BillingInvoice $invoice): void
    {
        $subscription = Subscription::query()->whereKey($invoice->subscription_id)->lockForUpdate()->firstOrFail();

        if ($subscription->status === Subscription::STATUS_CANCELLED) {
            return;
        }

        $subscription->update([
            'status' => Subscription::STATUS_ACTIVE,
            'past_due_at' => null,
            'grace_ends_at' => null,
            'restricted_at' => null,
            'current_period_ends_at' => $invoice->period_end->copy()->endOfDay(),
        ]);

        $tenant = $subscription->tenant;

        if ($tenant !== null) {
            $tenant->update(['status' => Tenant::STATUS_ACTIVE]);
        }
    }

    /**
     * Resolve the pinned base price for a subscription, preferring its
     * immutable PlanPrice row (grandfathering), then an active PlanPrice on its
     * PlanVersion, and finally the legacy columns on Plan.
     *
     * @return array{amount_minor: int, currency: string, cycle: string, plan_version_id: int|null, plan_price_id: int|null}
     */
    public function resolveBasePrice(Subscription $subscription): array
    {
        $plan = $subscription->plan;
        $cycle = $subscription->billing_cycle === 'annual' ? 'annual' : 'monthly';

        if ($subscription->planPrice !== null) {
            return [
                'amount_minor' => (int) $subscription->planPrice->amount_minor,
                'currency' => (string) $subscription->planPrice->currency,
                'cycle' => (string) $subscription->planPrice->interval,
                'plan_version_id' => $subscription->plan_version_id,
                'plan_price_id' => $subscription->plan_price_id,
            ];
        }

        $pricing = app(FeaturePricingService::class);
        $version = $subscription->planVersion ?? ($plan !== null ? $pricing->latestPublishedVersion($plan) : null);

        if ($version !== null) {
            $price = $pricing->forPlanVersion($version, now(), $plan?->currency ?? 'NGN', $cycle)
                ?? $pricing->forPlanVersion($version, now(), $plan?->currency ?? 'NGN', 'monthly');

            if ($price !== null) {
                return [
                    'amount_minor' => (int) $price->amount_minor,
                    'currency' => (string) $price->currency,
                    'cycle' => (string) $price->interval,
                    'plan_version_id' => $version->id,
                    'plan_price_id' => $price->id,
                ];
            }
        }

        $fallbackCycle = $cycle === 'annual' && $plan?->annual_price_minor !== null && $plan->annual_price_minor > 0
            ? 'annual'
            : 'monthly';
        $fallbackAmount = $fallbackCycle === 'annual'
            ? (int) ($plan?->annual_price_minor ?? 0)
            : (int) ($plan?->monthly_price_minor ?? 0);

        return [
            'amount_minor' => $fallbackAmount,
            'currency' => (string) ($plan?->currency ?? 'NGN'),
            'cycle' => $fallbackCycle,
            'plan_version_id' => $version?->id,
            'plan_price_id' => null,
        ];
    }

    private function resolveTargetPlanAmount(Plan $plan, string $cycle, ?PlanPrice $targetPrice = null): int
    {
        if ($targetPrice !== null) {
            return (int) $targetPrice->amount_minor;
        }

        $pricing = app(FeaturePricingService::class);
        $version = $pricing->latestPublishedVersion($plan);

        if ($version !== null) {
            $interval = $cycle === 'annual' ? 'annual' : 'monthly';
            $price = $pricing->forPlanVersion($version, now(), $plan->currency, $interval)
                ?? $pricing->forPlanVersion($version, now(), $plan->currency, 'monthly');

            if ($price !== null) {
                return (int) $price->amount_minor;
            }
        }

        if ($cycle === 'annual' && $plan->annual_price_minor !== null && $plan->annual_price_minor > 0) {
            return (int) $plan->annual_price_minor;
        }

        return (int) $plan->monthly_price_minor;
    }

    private function periodInvoiceNumber(Subscription $subscription, CarbonInterface $periodStart): string
    {
        return sprintf(
            '%s-%s-%d',
            config()->string('billing.invoice_prefix'),
            $periodStart->format('Ym'),
            $subscription->id,
        );
    }
}
