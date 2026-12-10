<?php

namespace App\Http\Controllers;

use App\Models\Addon;
use App\Models\ApiKey;
use App\Models\BillingInvoice;
use App\Models\BillingPaymentClaim;
use App\Models\BillingPaymentIntent;
use App\Models\Branch;
use App\Models\Plan;
use App\Models\Room;
use App\Models\Subscription;
use App\Models\SubscriptionItem;
use App\Services\Billing\PlatformPaymentService;
use App\Services\BillingService;
use App\Services\EntitlementService;
use App\Services\Feature\PricingService;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The tenant-facing billing screen: what the active branch pays, what it can
 * buy, and what it owes. Writes live in the Billing* controllers.
 */
class BillingController extends Controller
{
    public function index(
        Request $request,
        EntitlementService $entitlements,
        BillingService $billing,
        PlatformPaymentService $payments,
    ): Response {
        $branch = $this->branch($request);
        $cycle = $branch->subscription?->billing_cycle === 'annual' ? 'annual' : 'monthly';

        $subscription = Subscription::query()
            ->with(['plan', 'planPrice', 'scheduledPlan'])
            ->where('branch_id', $branch->id)
            ->first();

        $invoices = BillingInvoice::query()
            ->with('lines')
            ->where('branch_id', $branch->id)
            ->orderByDesc('period_start')
            ->orderByDesc('id')
            ->limit(24)
            ->get();

        $pendingIntents = BillingPaymentIntent::query()
            ->whereIn('billing_invoice_id', $invoices->pluck('id'))
            ->where('status', BillingPaymentIntent::STATUS_PENDING)
            ->get()
            ->keyBy('billing_invoice_id');

        $pendingClaims = BillingPaymentClaim::query()
            ->whereIn('billing_invoice_id', $invoices->pluck('id'))
            ->where('status', BillingPaymentClaim::STATUS_PENDING)
            ->get()
            ->keyBy('billing_invoice_id');

        return Inertia::render('billing/Index', [
            'branch' => [
                'id' => $branch->id,
                'name' => $branch->name,
                'currency' => $branch->currency_code,
            ],
            'subscription' => $subscription === null ? null : $this->subscriptionPayload($subscription, $billing),
            'addons' => $this->activeAddons($subscription),
            'catalogue' => $this->catalogue($branch, $subscription, $cycle),
            'plans' => $this->planCatalogue($branch, $subscription, $cycle),
            'invoices' => $invoices->map(fn (BillingInvoice $invoice): array => $this->invoicePayload($invoice, $pendingIntents, $pendingClaims))->values(),
            'limits' => $this->limits($branch, $entitlements),
            'hotel' => $this->hotelRollup($request, $branch),
            'payments' => [
                'selfService' => (bool) config('billing.self_service'),
                'providers' => $payments->providers(),
                'bank' => config('billing.bank_details'),
            ],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function subscriptionPayload(Subscription $subscription, BillingService $billing): array
    {
        $base = $billing->resolveBasePrice($subscription);

        return [
            'id' => $subscription->id,
            'plan' => [
                'key' => $subscription->plan?->key,
                'name' => $subscription->plan?->name,
                'description' => $subscription->plan?->description,
            ],
            'billing_cycle' => $subscription->billing_cycle,
            'status' => $subscription->status,
            'amount_minor' => $base['amount_minor'],
            'currency' => $base['currency'],
            'interval' => $base['cycle'],
            'trial_ends_at' => $subscription->trial_ends_at?->toIso8601String(),
            'current_period_ends_at' => $subscription->current_period_ends_at?->toIso8601String(),
            'past_due_at' => $subscription->past_due_at?->toIso8601String(),
            'grace_ends_at' => $subscription->grace_ends_at?->toIso8601String(),
            'restricted_at' => $subscription->restricted_at?->toIso8601String(),
            'scheduled_change_at' => $subscription->scheduled_change_at?->toIso8601String(),
            'scheduled_plan' => $subscription->scheduledPlan?->only(['id', 'key', 'name']),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function activeAddons(?Subscription $subscription): array
    {
        if ($subscription === null) {
            return [];
        }

        return SubscriptionItem::query()
            ->with(['addon:id,key,name,description', 'addonPrice'])
            ->where('subscription_id', $subscription->id)
            ->where('item_type', 'addon')
            ->where('status', 'active')
            ->whereNotNull('addon_id')
            ->where('price_minor', '>', 0)
            ->orderBy('id')
            ->get()
            ->unique('addon_id')
            ->map(fn (SubscriptionItem $item): array => [
                'id' => $item->addon_id,
                'key' => $item->addon?->key,
                'name' => $item->addon?->name,
                'description' => $item->addon?->description,
                'amount_minor' => (int) $item->price_minor,
                'currency' => $item->currency,
                'interval' => $item->addonPrice?->interval,
                'effective_from' => $item->effective_from?->toDateString(),
            ])
            ->values()
            ->all();
    }

    /**
     * Every active add-on with the price that applies to this branch's cycle.
     *
     * @return array<int, array<string, mixed>>
     */
    private function catalogue(Branch $branch, ?Subscription $subscription, string $cycle): array
    {
        $active = SubscriptionItem::query()
            ->whereIn('subscription_id', Subscription::query()
                ->where('branch_id', $branch->id)
                ->select('id'))
            ->where('item_type', 'addon')
            ->where('status', 'active')
            ->whereNotNull('addon_id')
            ->where('price_minor', '>', 0)
            ->pluck('addon_id')
            ->all();

        $pricing = app(PricingService::class);

        return Addon::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->get()
            ->map(function (Addon $addon) use ($branch, $pricing, $cycle, $active): array {
                $price = $pricing->priceForAddon($addon->id, now(), $branch->currency_code, $cycle);

                return [
                    'id' => $addon->id,
                    'key' => $addon->key,
                    'name' => $addon->name,
                    'description' => $addon->description,
                    'amount_minor' => $price?->amount_minor,
                    'currency' => $price?->currency ?? $branch->currency_code,
                    'interval' => $price?->interval ?? $cycle,
                    'active' => in_array($addon->id, $active, true),
                ];
            })
            ->values()
            ->all();
    }

    /**
     * Active, non-enterprise plans the tenant may switch to.
     *
     * @return array<int, array<string, mixed>>
     */
    private function planCatalogue(Branch $branch, ?Subscription $subscription, string $cycle): array
    {
        $pricing = app(PricingService::class);
        $currentAmount = $subscription === null
            ? 0
            : app(BillingService::class)->resolveBasePrice($subscription)['amount_minor'];

        return Plan::query()
            ->where('is_active', true)
            ->where('is_enterprise', false)
            ->orderBy('sort_order')
            ->get()
            ->map(function (Plan $plan) use ($pricing, $cycle, $subscription, $currentAmount): array {
                $version = $pricing->latestPublishedVersion($plan);
                $price = $version !== null
                    ? $pricing->forPlanVersion($version, now(), $plan->currency, $cycle)
                    : null;

                $amount = (int) ($price?->amount_minor
                    ?? ($cycle === 'annual' ? $plan->annual_price_minor : $plan->monthly_price_minor)
                    ?? 0);

                return [
                    'id' => $plan->id,
                    'key' => $plan->key,
                    'name' => $plan->name,
                    'description' => $plan->description,
                    'highlights' => $plan->highlights ?? [],
                    'amount_minor' => $amount,
                    'currency' => $price?->currency ?? $plan->currency,
                    'interval' => $cycle,
                    'current' => $subscription?->plan_id === $plan->id,
                    'upgrade' => $subscription !== null
                        && $subscription->plan_id !== $plan->id
                        && $amount > $currentAmount,
                ];
            })
            ->values()
            ->all();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function limits(Branch $branch, EntitlementService $entitlements): array
    {
        $rooms = Room::query()->where('branch_id', $branch->id)->count();
        $apiKeys = ApiKey::query()->where('branch_id', $branch->id)->count();

        return [
            [
                'key' => 'limits.rooms.max',
                'label' => 'Rooms',
                'limit' => $entitlements->limitForBranch($branch, 'limits.rooms.max'),
                'used' => $rooms,
            ],
            [
                'key' => 'limits.api.keys.max',
                'label' => 'API keys',
                'limit' => $entitlements->limitForBranch($branch, 'limits.api.keys.max'),
                'used' => $apiKeys,
            ],
        ];
    }

    /**
     * Read-only roll-up across the branches this user can see, so a
     * multi-property owner sees one outstanding total.
     *
     * @return array<string, mixed>
     */
    private function hotelRollup(Request $request, Branch $branch): array
    {
        $user = $request->user();

        $branchIds = $user?->is_global_admin
            ? Branch::query()->where('is_active', true)->pluck('id')
            : ($user?->branches()->where('branches.is_active', true)->pluck('branches.id') ?? collect());

        $subscriptions = Subscription::query()
            ->with('plan:id,name')
            ->whereIn('branch_id', $branchIds)
            ->get()
            ->keyBy('branch_id');

        $outstanding = BillingInvoice::query()
            ->selectRaw('branch_id, sum(total_minor) as due_minor')
            ->whereIn('branch_id', $branchIds)
            ->where('status', BillingInvoice::STATUS_ISSUED)
            ->groupBy('branch_id')
            ->pluck('due_minor', 'branch_id');

        $branches = Branch::query()
            ->whereIn('id', $branchIds)
            ->orderBy('name')
            ->get()
            ->map(fn (Branch $item): array => [
                'id' => $item->id,
                'name' => $item->name,
                'currency' => $item->currency_code,
                'plan' => $subscriptions->get($item->id)?->plan?->name,
                'status' => $subscriptions->get($item->id)?->status,
                'outstanding_minor' => (int) ($outstanding[$item->id] ?? 0),
                'current' => $item->id === $branch->id,
            ]);

        return [
            'branches' => $branches->values(),
            'outstanding_minor' => (int) $outstanding->sum(),
            'currency' => $branch->currency_code,
        ];
    }

    /**
     * @param  Collection<int, BillingPaymentIntent>  $intents
     * @param  Collection<int, BillingPaymentClaim>  $claims
     * @return array<string, mixed>
     */
    private function invoicePayload(BillingInvoice $invoice, Collection $intents, Collection $claims): array
    {
        $intent = $intents->get($invoice->id);
        $claim = $claims->get($invoice->id);

        return [
            'id' => $invoice->id,
            'number' => $invoice->number,
            'period_start' => $invoice->period_start->toDateString(),
            'period_end' => $invoice->period_end->toDateString(),
            'currency' => $invoice->currency,
            'subtotal_minor' => $invoice->subtotal_minor,
            'tax_minor' => $invoice->tax_minor,
            'total_minor' => $invoice->total_minor,
            'status' => $invoice->status,
            'issued_at' => $invoice->issued_at?->toIso8601String(),
            'due_at' => $invoice->due_at?->toIso8601String(),
            'paid_at' => $invoice->paid_at?->toIso8601String(),
            'lines' => $invoice->lines->map(fn ($line): array => [
                'description' => $line->description,
                'quantity' => $line->quantity,
                'amount_minor' => $line->amount_minor,
            ])->values(),
            'pending_intent' => $intent === null ? null : [
                'provider' => $intent->provider,
                'checkout_url' => $intent->checkout_url,
            ],
            'pending_claim' => $claim === null ? null : [
                'reference' => $claim->reference,
                'amount_minor' => $claim->amount_minor,
            ],
        ];
    }

    private function branch(Request $request): Branch
    {
        $branch = $request->input('_branch');

        abort_unless($branch instanceof Branch, 404);

        return $branch;
    }
}
