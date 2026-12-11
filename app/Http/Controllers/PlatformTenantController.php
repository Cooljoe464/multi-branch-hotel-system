<?php

namespace App\Http\Controllers;

use App\Models\Addon;
use App\Models\AddonPrice;
use App\Models\ApprovalRequest;
use App\Models\BillingInvoice;
use App\Models\Branch;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\SubscriptionItem;
use App\Models\Tenant;
use App\Services\EntitlementService;
use App\Services\Platform\PlatformAuditLogger;
use App\Services\Platform\TenantLifecycleService;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Platform tenant surface: lifecycle state (suspend, reactivate, cancel,
 * deletion request) for every tenant on the platform, plus the overview
 * list. Restricted lifecycle changes run through the two-approver workflow
 * and are written to the immutable audit trail.
 */
class PlatformTenantController extends Controller
{
    public function __construct(private readonly PlatformAuditLogger $audit) {}

    public function index(Request $request): Response
    {
        $this->ensurePlatformAccess($request);

        $tenants = Tenant::query()
            ->with([
                'branches' => fn ($query) => $query->orderByDesc('is_primary')->orderBy('id'),
                'branches.subscription.plan:id,key,name',
                'subscriptions.plan:id,key,name',
                'subscriptions.planPrice:id,amount_minor,currency,interval',
            ])
            ->orderBy('id')
            ->get()
            ->map(fn (Tenant $tenant): array => [
                'id' => $tenant->id,
                'name' => $tenant->name,
                'status' => $tenant->status,
                'status_reason' => $tenant->status_reason,
                'suspended_at' => $tenant->suspended_at?->toIso8601String(),
                'cancelled_at' => $tenant->cancelled_at?->toIso8601String(),
                'deletion_requested_at' => $tenant->deletion_requested_at?->toIso8601String(),
                'branches_count' => $tenant->branches->count(),
                'branches' => $tenant->branches->map(fn (Branch $branch): array => [
                    'id' => $branch->id,
                    'name' => $branch->name,
                    'code' => $branch->code,
                    'city' => $branch->city,
                    'is_active' => $branch->is_active,
                    'subscription' => $branch->subscription === null ? null : [
                        'id' => $branch->subscription->id,
                        'status' => $branch->subscription->status,
                        'plan_key' => $branch->subscription->plan->key,
                        'plan_name' => $branch->subscription->plan->name,
                        'billing_cycle' => $branch->subscription->billing_cycle,
                        'amount_minor' => $branch->subscription->planPrice?->amount_minor,
                        'currency' => $branch->subscription->planPrice?->currency,
                    ],
                ])->values()->all(),
                'subscription' => $this->subscriptionPayload($tenant->currentSubscription()),
            ])
            ->values()
            ->all();

        return Inertia::render('platform/Tenants', [
            'tenants' => $tenants,
        ]);
    }

    public function show(Request $request, Tenant $tenant): Response
    {
        $this->ensurePlatformAccess($request);

        $tenant->load([
            'branches' => fn ($query) => $query->orderByDesc('is_primary')->orderBy('id'),
            'branches.subscription.plan:id,key,name',
            'branches.subscription.planVersion:id,version',
            'branches.subscription.planPrice:id,amount_minor,currency,interval',
            'branches.subscription.scheduledPlan:id,key,name',
            'branches.subscription.items.addon:id,name',
            'subscriptions',
        ]);

        $branches = $tenant->branches->map(function (Branch $branch): array {
            $subscription = $branch->subscription;
            $addons = [];

            if ($subscription !== null && $subscription->items !== null) {
                $addons = $subscription->items
                    ->filter(fn (SubscriptionItem $item): bool => $item->item_type === 'addon' && $item->addon_id !== null && $item->price_minor > 0)
                    ->map(fn (SubscriptionItem $item): array => [
                        'id' => $item->addon?->id,
                        'name' => $item->addon?->name,
                        'price_minor' => $item->price_minor,
                        'currency' => $item->currency,
                    ])
                    ->unique('id')
                    ->values()
                    ->all();
            }

            return [
                'id' => $branch->id,
                'name' => $branch->name,
                'code' => $branch->code,
                'city' => $branch->city,
                'is_active' => $branch->is_active,
                'subscription' => $subscription === null ? null : [
                    'id' => $subscription->id,
                    'status' => $subscription->status,
                    'plan_key' => $subscription->plan->key,
                    'plan_name' => $subscription->plan->name,
                    'plan_version' => $subscription->planVersion?->version,
                    'billing_cycle' => $subscription->billing_cycle,
                    'amount_minor' => $subscription->planPrice?->amount_minor,
                    'currency' => $subscription->planPrice?->currency,
                    'current_period_ends_at' => $subscription->current_period_ends_at?->toDateString(),
                    'scheduled_plan_key' => $subscription->scheduledPlan?->key,
                    'scheduled_plan_name' => $subscription->scheduledPlan?->name,
                ],
                'addons' => $addons,
            ];
        })->values()->all();

        return Inertia::render('platform/Tenants/Show', [
            'tenant' => [
                'id' => $tenant->id,
                'name' => $tenant->name,
                'status' => $tenant->status,
                'billing_email' => $tenant->billing_email,
                'branches' => $branches,
                'subscription' => $this->subscriptionPayload($tenant->currentSubscription()),
            ],
            'plans' => Plan::query()->where('is_active', true)->orderBy('sort_order')->get(['id', 'key', 'name']),
            'approvals' => ApprovalRequest::query()
                ->where('status', ApprovalRequest::STATUS_APPROVED)
                ->orderByDesc('id')
                ->limit(50)
                ->get(['id', 'action', 'created_at'])
                ->map(fn (ApprovalRequest $approval): array => [
                    'id' => $approval->id,
                    'action' => $approval->action,
                    'created_at' => $approval->created_at?->toIso8601String(),
                ])
                ->values()
                ->all(),
            'isGlobalAdmin' => (bool) $request->user()?->is_global_admin,
            'addons' => Addon::query()
                ->where('is_active', true)
                ->with(['prices' => fn ($query) => $query->where('status', 'published')->orderByDesc('effective_from')])
                ->orderBy('sort_order')
                ->get()
                ->map(fn (Addon $addon): array => [
                    'id' => $addon->id,
                    'name' => $addon->name,
                    'prices' => $addon->prices->map(fn (AddonPrice $price): array => [
                        'interval' => $price->interval,
                        'amount_minor' => $price->amount_minor,
                        'currency' => $price->currency,
                    ])->values()->all(),
                ])->values()->all(),
        ]);
    }

    /**
     * Read-only consolidated statement for the hotel: every branch's invoices
     * for the selected period, rolled up into hotel totals. Branches keep
     * their own invoices; this view only aggregates them.
     */
    public function statement(Request $request, Tenant $tenant): Response
    {
        $this->ensurePlatformAccess($request);

        $period = $request->query('period');
        $anchor = is_string($period) && preg_match('/^\d{4}-\d{2}$/', $period) === 1
            ? Carbon::createFromFormat('Y-m-d', $period.'-01')->startOfMonth()
            : Carbon::now()->startOfMonth();
        $from = $anchor->copy();
        $to = $anchor->copy()->endOfMonth();

        $tenant->load([
            'branches' => fn ($query) => $query->orderByDesc('is_primary')->orderBy('id'),
            'branches.subscription.plan:id,key,name',
        ]);

        $invoicesByBranch = BillingInvoice::query()
            ->where('tenant_id', $tenant->id)
            ->where('status', '!=', BillingInvoice::STATUS_VOID)
            ->whereDate('period_start', '<=', $to->toDateString())
            ->whereDate('period_end', '>=', $from->toDateString())
            ->with([
                'lines:id,billing_invoice_id,description,quantity,unit_amount_minor,amount_minor',
            ])
            ->orderBy('issued_at')
            ->orderBy('id')
            ->get()
            ->groupBy(fn (BillingInvoice $invoice): int => $invoice->branch_id ?? 0);

        $branches = $tenant->branches->map(function ($branch) use ($invoicesByBranch): array {
            $invoices = $invoicesByBranch->get($branch->id, collect());
            $subscription = $branch->subscription;

            return [
                'id' => $branch->id,
                'name' => $branch->name,
                'code' => $branch->code,
                'plan_name' => $subscription?->plan?->name,
                'subtotal_minor' => (int) $invoices->sum('subtotal_minor'),
                'tax_minor' => (int) $invoices->sum('tax_minor'),
                'total_minor' => (int) $invoices->sum('total_minor'),
                'invoices' => $invoices->map(fn (BillingInvoice $invoice): array => [
                    'id' => $invoice->id,
                    'number' => $invoice->number,
                    'status' => $invoice->status,
                    'period_start' => $invoice->period_start->toDateString(),
                    'period_end' => $invoice->period_end->toDateString(),
                    'currency' => $invoice->currency,
                    'subtotal_minor' => $invoice->subtotal_minor,
                    'tax_minor' => $invoice->tax_minor,
                    'total_minor' => $invoice->total_minor,
                    'lines' => $invoice->lines->map(fn ($line): array => [
                        'description' => $line->description,
                        'quantity' => $line->quantity,
                        'unit_amount_minor' => $line->unit_amount_minor,
                        'amount_minor' => $line->amount_minor,
                    ])->values()->all(),
                ])->values()->all(),
            ];
        })->values()->all();

        $unassigned = $invoicesByBranch->get(0, collect());
        if ($unassigned->isNotEmpty()) {
            $branches[] = [
                'id' => null,
                'name' => 'Unassigned (legacy tenant invoices)',
                'code' => null,
                'plan_name' => null,
                'subtotal_minor' => (int) $unassigned->sum('subtotal_minor'),
                'tax_minor' => (int) $unassigned->sum('tax_minor'),
                'total_minor' => (int) $unassigned->sum('total_minor'),
                'invoices' => $unassigned->map(fn (BillingInvoice $invoice): array => [
                    'id' => $invoice->id,
                    'number' => $invoice->number,
                    'status' => $invoice->status,
                    'period_start' => $invoice->period_start->toDateString(),
                    'period_end' => $invoice->period_end->toDateString(),
                    'currency' => $invoice->currency,
                    'subtotal_minor' => $invoice->subtotal_minor,
                    'tax_minor' => $invoice->tax_minor,
                    'total_minor' => $invoice->total_minor,
                    'lines' => $invoice->lines->map(fn ($line): array => [
                        'description' => $line->description,
                        'quantity' => $line->quantity,
                        'unit_amount_minor' => $line->unit_amount_minor,
                        'amount_minor' => $line->amount_minor,
                    ])->values()->all(),
                ])->values()->all(),
            ];
        }

        $allInvoices = $invoicesByBranch->flatten();

        return Inertia::render('platform/Tenants/Statement', [
            'tenant' => [
                'id' => $tenant->id,
                'name' => $tenant->name,
                'billing_email' => $tenant->billing_email,
            ],
            'period' => [
                'key' => $from->format('Y-m'),
                'from' => $from->toDateString(),
                'to' => $to->toDateString(),
                'label' => $from->format('F Y'),
            ],
            'branches' => $branches,
            'totals' => [
                'subtotal_minor' => (int) $allInvoices->sum('subtotal_minor'),
                'tax_minor' => (int) $allInvoices->sum('tax_minor'),
                'total_minor' => (int) $allInvoices->sum('total_minor'),
                'outstanding_minor' => (int) $allInvoices
                    ->whereIn('status', [BillingInvoice::STATUS_ISSUED, BillingInvoice::STATUS_FROZEN])
                    ->sum('total_minor'),
                'paid_minor' => (int) $allInvoices
                    ->where('status', BillingInvoice::STATUS_PAID)
                    ->sum('total_minor'),
                'invoice_count' => $allInvoices->count(),
            ],
        ]);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function subscriptionPayload(?Subscription $subscription): ?array
    {
        if ($subscription === null) {
            return null;
        }

        return [
            'id' => $subscription->id,
            'status' => $subscription->status,
            'plan_key' => $subscription->plan->key,
            'plan_name' => $subscription->plan->name,
        ];
    }

    public function suspend(Request $request, Tenant $tenant): RedirectResponse
    {
        $this->ensureTenantLifecycleManager($request);

        $request->validate([
            'reason' => ['required', 'string', 'max:255'],
            'approval_request_id' => ['nullable', 'integer', 'exists:approval_requests,id'],
        ]);

        try {
            (new TenantLifecycleService($tenant, $this->audit, app(EntitlementService::class)))
                ->suspend($request->string('reason')->value(), $request->filled('approval_request_id') ? $request->integer('approval_request_id') : null);
        } catch (DomainException $exception) {
            return back()->withErrors(['lifecycle' => $exception->getMessage()]);
        }

        return back()->with('success', 'Tenant suspended.');
    }

    public function reactivate(Request $request, Tenant $tenant): RedirectResponse
    {
        $this->ensureTenantLifecycleManager($request);

        try {
            (new TenantLifecycleService($tenant, $this->audit, app(EntitlementService::class)))->reactivate();
        } catch (DomainException $exception) {
            return back()->withErrors(['lifecycle' => $exception->getMessage()]);
        }

        return back()->with('success', 'Tenant reactivated.');
    }

    public function cancel(Request $request, Tenant $tenant): RedirectResponse
    {
        $this->ensureTenantLifecycleManager($request);

        $request->validate([
            'reason' => ['required', 'string', 'max:255'],
            'approval_request_id' => ['nullable', 'integer', 'exists:approval_requests,id'],
        ]);

        try {
            (new TenantLifecycleService($tenant, $this->audit, app(EntitlementService::class)))
                ->cancel($request->string('reason')->value(), $request->filled('approval_request_id') ? $request->integer('approval_request_id') : null);
        } catch (DomainException $exception) {
            return back()->withErrors(['lifecycle' => $exception->getMessage()]);
        }

        return back()->with('success', 'Tenant cancelled.');
    }

    public function requestDeletion(Request $request, Tenant $tenant): RedirectResponse
    {
        $this->ensureTenantLifecycleManager($request);

        $request->validate([
            'reason' => ['required', 'string', 'max:255'],
        ]);

        (new TenantLifecycleService($tenant, $this->audit, app(EntitlementService::class)))
            ->requestDeletion($request->string('reason')->value(), (int) $request->user()->id);

        return back()->with('success', 'Tenant deletion requested.');
    }

    private function ensurePlatformAccess(Request $request): void
    {
        abort_unless($request->user()?->can('platform.access.view') === true, 403);
    }

    private function ensureTenantLifecycleManager(Request $request): void
    {
        abort_unless($request->user()?->can('platform.tenants.manage') === true, 403);
    }
}
