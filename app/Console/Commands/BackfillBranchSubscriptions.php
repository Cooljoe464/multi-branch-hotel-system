<?php

namespace App\Console\Commands;

use App\Models\BillingInvoice;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Services\SubscriptionService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Moves legacy tenant-owned subscriptions onto each hotel's primary branch and
 * gives branches without one a trial, so billing can run per property.
 */
class BackfillBranchSubscriptions extends Command
{
    protected $signature = 'platform:backfill-branch-subscriptions {--dry-run : Report what would change without writing}';

    protected $description = 'Move tenant subscriptions to branches and create branch trials where missing';

    public function handle(SubscriptionService $subscriptions): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $moved = 0;
        $created = 0;

        Tenant::query()->with('branches')->orderBy('id')->each(function (Tenant $tenant) use ($dryRun, $subscriptions, &$moved, &$created): void {
            $primary = $tenant->primaryBranch();

            if ($primary === null) {
                $this->warn("Tenant {$tenant->id} ({$tenant->name}) has no branch; skipped.");

                return;
            }

            $subscription = Subscription::query()
                ->where('tenant_id', $tenant->id)
                ->whereNull('branch_id')
                ->orderBy('id')
                ->first();

            if ($subscription !== null) {
                $this->line("Tenant {$tenant->id}: move subscription {$subscription->id} to branch {$primary->id} ({$primary->name}).");

                if (! $dryRun) {
                    DB::transaction(function () use ($subscription, $primary): void {
                        $subscription->update(['branch_id' => $primary->id]);
                        BillingInvoice::query()
                            ->where('subscription_id', $subscription->id)
                            ->whereNull('branch_id')
                            ->update(['branch_id' => $primary->id]);
                    });
                }

                $moved++;

                return;
            }

            if ($primary->subscription === null) {
                $this->line("Tenant {$tenant->id}: create a starter trial on branch {$primary->id}.");

                if (! $dryRun) {
                    $subscriptions->startTrialForBranch($primary, 'starter', (int) config('billing.trial_days'));
                }

                $created++;
            }
        });

        $this->info(($dryRun ? '[dry run] ' : '')."Moved {$moved} subscription(s); created {$created} trial(s).");

        return self::SUCCESS;
    }
}
