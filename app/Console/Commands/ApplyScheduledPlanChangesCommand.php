<?php

namespace App\Console\Commands;

use App\Services\SubscriptionService;
use App\Support\TenantDatabaseContext;
use Illuminate\Console\Command;

class ApplyScheduledPlanChangesCommand extends Command
{
    protected $signature = 'subscriptions:apply-scheduled-changes';

    protected $description = 'Apply all due end-of-cycle scheduled plan changes (downgrades).';

    public function handle(SubscriptionService $subscriptions, TenantDatabaseContext $context): int
    {
        $applied = $context->run(null, null, fn (): int => $subscriptions->applyScheduledChanges(), isGlobalAdmin: true);

        $this->info("Applied {$applied} scheduled plan change(s).");

        return self::SUCCESS;
    }
}
