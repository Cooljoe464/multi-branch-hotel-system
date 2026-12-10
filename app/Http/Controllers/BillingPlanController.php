<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Plan;
use App\Models\PlanEntitlement;
use App\Models\Room;
use App\Models\Subscription;
use App\Services\BillingService;
use App\Services\Platform\PlatformAuditLogger;
use App\Services\SubscriptionService;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Tenant-initiated plan changes: an upgrade switches immediately with a
 * prorated charge, a downgrade is scheduled for the end of the period.
 */
class BillingPlanController extends Controller
{
    public function __construct(private readonly PlatformAuditLogger $audit) {}

    public function store(Request $request, BillingService $billing, SubscriptionService $subscriptions): RedirectResponse
    {
        abort_unless((bool) config('billing.self_service'), 403, 'Self-service billing is disabled.');

        $branch = $this->branch($request);
        $user = $request->user();
        abort_unless($user !== null, 401);

        $data = $request->validate([
            'plan_id' => ['required', 'integer', 'exists:plans,id'],
            'timing' => ['required', 'string', 'in:immediate,end_of_cycle'],
        ]);

        $subscription = $branch->subscription;

        if (! $subscription instanceof Subscription) {
            return back()->withErrors(['plan' => 'This property has no plan yet — contact support.']);
        }

        $plan = Plan::query()->whereKey($data['plan_id'])->where('is_active', true)->first();

        if ($plan === null) {
            return back()->withErrors(['plan' => 'That plan is not available.']);
        }

        if ($plan->is_enterprise) {
            return back()->withErrors(['plan' => 'Enterprise plans are arranged with our team.']);
        }

        if ($plan->id === $subscription->plan_id && $subscription->scheduled_plan_id === null) {
            return back()->withErrors(['plan' => 'This property is already on that plan.']);
        }

        if (($error = $this->roomLimitError($branch, $plan)) !== null) {
            return back()->withErrors(['plan' => $error]);
        }

        $previousPlan = $subscription->plan?->key;

        if ($data['timing'] === 'end_of_cycle') {
            $subscriptions->assignPlanToBranch(
                $branch,
                $plan->id,
                $user->id,
                'Tenant scheduled plan change',
                'end_of_cycle',
            );

            $this->audit->record(
                $user,
                'billing',
                'plan.schedule',
                'branch',
                $branch->id,
                $branch->tenant_id,
                'Tenant scheduled a plan change',
                ['plan_key' => $previousPlan],
                ['plan_key' => $plan->key],
                ipAddress: $request->ip(),
            );

            return back()->with('success', $plan->name.' will start on your next billing date.');
        }

        $quote = $billing->quotePlanChange(
            $subscription,
            $plan,
            $subscription->periodStart(),
            $subscription->periodEndsAt(),
        );

        try {
            if ($subscription->status !== Subscription::STATUS_TRIALING) {
                $billing->generateInvoice($subscription, now());
            }

            $subscriptions->assignPlanToBranch(
                $branch,
                $plan->id,
                $user->id,
                'Tenant immediate plan change',
                'immediate',
            );

            $invoice = $billing->generateProrationInvoice(
                $subscription->fresh(),
                'PLAN-'.$plan->id,
                'Plan change to '.$plan->name.' ('.$quote['days'].' days)',
                $quote['amount_minor'],
                $quote['tax_minor'],
            );
        } catch (DomainException $exception) {
            return back()->withErrors(['plan' => $exception->getMessage()]);
        }

        $this->audit->record(
            $user,
            'billing',
            'plan.change',
            'branch',
            $branch->id,
            $branch->tenant_id,
            'Tenant changed plan',
            ['plan_key' => $previousPlan],
            ['plan_key' => $plan->key, 'charge_minor' => $quote['amount_minor']],
            ['invoice_id' => $invoice?->id, 'prorated_days' => $quote['days']],
            ipAddress: $request->ip(),
        );

        $message = $quote['amount_minor'] > 0
            ? 'Plan changed to '.$plan->name.'. A prorated invoice for '.$quote['days'].' days was issued.'
            : 'Plan changed to '.$plan->name.'.';

        return back()->with('success', $message);
    }

    public function cancel(Request $request, SubscriptionService $subscriptions): RedirectResponse
    {
        abort_unless((bool) config('billing.self_service'), 403, 'Self-service billing is disabled.');

        $branch = $this->branch($request);
        $user = $request->user();
        abort_unless($user !== null, 401);

        $subscription = $branch->subscription;

        if (! $subscription instanceof Subscription || $subscription->scheduled_plan_id === null) {
            return back()->withErrors(['plan' => 'There is no scheduled plan change to cancel.']);
        }

        $subscriptions->cancelScheduledPlanChange($subscription);

        $this->audit->record(
            $user,
            'billing',
            'plan.schedule.cancel',
            'branch',
            $branch->id,
            $branch->tenant_id,
            'Tenant cancelled a scheduled plan change',
            ipAddress: $request->ip(),
        );

        return back()->with('success', 'Scheduled plan change cancelled.');
    }

    private function roomLimitError(Branch $branch, Plan $plan): ?string
    {
        $limit = PlanEntitlement::query()
            ->where('plan_id', $plan->id)
            ->where('entitlement_key', 'limits.rooms.max')
            ->value('value');

        if ($limit === null) {
            return null;
        }

        $rooms = Room::query()->where('branch_id', $branch->id)->count();

        if ($rooms > (int) $limit) {
            return 'That plan allows '.$limit.' rooms; this property has '.$rooms.' rooms. Choose a larger plan with more capacity.';
        }

        return null;
    }

    private function branch(Request $request): Branch
    {
        $branch = $request->input('_branch');

        abort_unless($branch instanceof Branch, 404);

        return $branch;
    }
}
