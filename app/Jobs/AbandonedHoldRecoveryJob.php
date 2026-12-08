<?php

namespace App\Jobs;

use App\Models\InventoryHold;
use App\Models\PublicPaymentIntent;
use App\Services\WebhookDispatcher;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Dispatches recovery webhooks for active inventory holds that are nearing
 * expiration without a completed payment intent, enabling hotels to send
 * abandoned-booking recovery links.
 */
class AbandonedHoldRecoveryJob implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $branchId) {}

    public function handle(WebhookDispatcher $webhooks): void
    {
        $holds = InventoryHold::query()
            ->where('branch_id', $this->branchId)
            ->whereNull('released_at')
            ->where('expires_at', '>', now())
            ->where('expires_at', '<=', now()->addMinutes(5))
            ->get();

        foreach ($holds as $hold) {
            $intent = PublicPaymentIntent::query()
                ->where('hold_id', $hold->id)
                ->first();

            if (! $intent instanceof PublicPaymentIntent || $intent->status !== 'pending') {
                continue;
            }

            $webhooks->dispatch('hold.abandoned_recovery', [
                'hold_id' => $hold->id,
                'intent_id' => $intent->id,
                'guest_email' => $intent->guest_email,
                'guest_name' => $intent->guest_name,
                'amount_minor' => $intent->amount_minor,
                'currency_code' => $intent->currency_code,
                'expires_at' => $hold->expires_at->toIso8601String(),
            ], $this->branchId);
        }
    }
}
