<?php

namespace App\Services;

use App\Models\Addon;
use App\Models\AddonPrice;
use App\Models\BillingInvoice;
use App\Models\Branch;
use App\Models\Subscription;
use App\Models\SubscriptionItem;
use App\Services\Feature\PricingService;
use DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Attaches and detaches paid add-ons on a branch subscription. The priced row
 * carries the monthly/annual amount; one zero-priced row per add-on feature
 * carries the entitlement keys that gate the routes.
 */
class AddonSubscriptionService
{
    public function __construct(
        private readonly PricingService $pricing,
        private readonly BillingService $billing,
    ) {}

    public function attach(Branch $branch, Addon $addon, ?int $actorId = null, string $reason = 'Add-on purchase'): Subscription
    {
        $subscription = $this->subscriptionFor($branch);
        $addon->loadMissing('features');

        if ($addon->features->isEmpty()) {
            throw new DomainException('This add-on has no features to grant.');
        }

        $price = $this->resolvePrice($addon, $branch, $subscription);
        $cycle = $subscription->billing_cycle === 'annual' ? 'annual' : 'monthly';

        DB::transaction(function () use ($branch, $addon, $subscription, $price, $cycle, $actorId, $reason): void {
            SubscriptionItem::query()
                ->where('subscription_id', $subscription->id)
                ->where('addon_id', $addon->id)
                ->delete();

            $effectiveFrom = now()->toDateString();
            $currency = (string) ($price->currency ?? $branch->currency_code);

            $subscription->items()->create([
                'item_type' => 'addon',
                'addon_id' => $addon->id,
                'addon_price_id' => $price->id,
                'entitlement_key' => null,
                'value_type' => null,
                'value' => null,
                'quantity' => 1,
                'price_minor' => $price->amount_minor,
                'currency' => $currency,
                'status' => 'active',
                'effective_from' => $effectiveFrom,
                'effective_until' => null,
                'reason' => $reason.' ('.$cycle.')',
                'created_by' => $actorId,
            ]);

            foreach ($addon->features as $feature) {
                $subscription->items()->create([
                    'item_type' => 'addon',
                    'addon_id' => $addon->id,
                    'addon_price_id' => $price->id,
                    'entitlement_key' => $feature->entitlement_key,
                    'value_type' => $feature->value_type ?? 'boolean',
                    'value' => $feature->value ?? 'true',
                    'quantity' => 1,
                    'price_minor' => 0,
                    'currency' => $currency,
                    'status' => 'active',
                    'effective_from' => $effectiveFrom,
                    'effective_until' => null,
                    'reason' => $reason,
                    'created_by' => $actorId,
                ]);
            }
        });

        app(EntitlementService::class)->flush();

        return $subscription->fresh(['items']);
    }

    public function detach(Branch $branch, Addon $addon): void
    {
        $subscription = $this->subscriptionFor($branch);

        SubscriptionItem::query()
            ->where('subscription_id', $subscription->id)
            ->where('addon_id', $addon->id)
            ->delete();

        app(EntitlementService::class)->flush();
    }

    /**
     * Buy an add-on mid-period: bill the period that is already open first (so
     * it cannot include the new add-on), then issue a prorated supplemental
     * invoice, then grant the entitlements so the feature unlocks immediately.
     * Trials are not charged; the first paid period invoices the add-on in
     * full.
     *
     * @return array{subscription: Subscription, invoice: BillingInvoice|null, quote: array{amount_minor: int, tax_minor: int, total_minor: int, days: int, days_in_period: int, period_start: string, period_end: string}}
     */
    public function purchase(Branch $branch, Addon $addon, ?int $actorId = null, string $reason = 'Self-service purchase'): array
    {
        $subscription = $this->subscriptionFor($branch);
        $addon->loadMissing('features');

        if (! $addon->is_active) {
            throw new DomainException('This add-on is not available.');
        }

        if ($addon->features->isEmpty()) {
            throw new DomainException('This add-on has no features to grant.');
        }

        if ($this->hasPricedItem($subscription, $addon)) {
            throw new DomainException('This add-on is already active on this property.');
        }

        $price = $this->resolvePrice($addon, $branch, $subscription);
        $quote = $this->billing->quoteAddonPurchase($subscription, (int) $price->amount_minor);

        if ($subscription->status !== Subscription::STATUS_TRIALING) {
            $this->billing->generateInvoice($subscription, now());
        }

        $invoice = $this->billing->generateProrationInvoice(
            $subscription,
            'ADDON-'.$addon->id,
            $addon->name.' add-on, prorated for '.$quote['days'].' of '.$quote['days_in_period'].' days',
            $quote['amount_minor'],
            $quote['tax_minor'],
        );

        $subscription = $this->attach($branch, $addon, $actorId, $reason);

        return [
            'subscription' => $subscription,
            'invoice' => $invoice,
            'quote' => $quote,
        ];
    }

    private function hasPricedItem(Subscription $subscription, Addon $addon): bool
    {
        return SubscriptionItem::query()
            ->where('subscription_id', $subscription->id)
            ->where('addon_id', $addon->id)
            ->where('item_type', 'addon')
            ->where('status', 'active')
            ->where('price_minor', '>', 0)
            ->exists();
    }

    /**
     * @return Collection<int, Addon>
     */
    public function activeAddons(Branch $branch): Collection
    {
        return Addon::query()
            ->whereIn('id', SubscriptionItem::query()
                ->whereIn('subscription_id', Subscription::query()
                    ->where('branch_id', $branch->id)
                    ->select('id'))
                ->where('item_type', 'addon')
                ->where('status', 'active')
                ->whereNotNull('addon_id')
                ->where('price_minor', '>', 0)
                ->select('addon_id'))
            ->orderBy('sort_order')
            ->get();
    }

    private function subscriptionFor(Branch $branch): Subscription
    {
        $subscription = Subscription::query()->where('branch_id', $branch->id)->first();

        if (! $subscription instanceof Subscription) {
            throw new DomainException('This property needs a plan before add-ons can be bought.');
        }

        return $subscription;
    }

    private function resolvePrice(Addon $addon, Branch $branch, Subscription $subscription): AddonPrice
    {
        $cycle = $subscription->billing_cycle === 'annual' ? 'annual' : 'monthly';

        $price = $this->pricing->priceForAddon($addon->id, now(), $branch->currency_code, $cycle)
            ?? AddonPrice::query()
                ->where('addon_id', $addon->id)
                ->where('status', 'published')
                ->where('interval', $cycle)
                ->whereDate('effective_from', '<=', now())
                ->where(fn ($query) => $query->whereNull('effective_until')->orWhereDate('effective_until', '>=', now()))
                ->orderByDesc('effective_from')
                ->first();

        if (! $price instanceof AddonPrice) {
            throw new DomainException('This add-on has no published price yet.');
        }

        return $price;
    }
}
