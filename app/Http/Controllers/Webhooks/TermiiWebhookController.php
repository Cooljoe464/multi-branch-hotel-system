<?php

namespace App\Http\Controllers\Webhooks;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class TermiiWebhookController extends Controller
{
    /**
     * Handle Termii Delivery Status Report (DSR) webhook callbacks.
     */
    public function handleDsr(Request $request): JsonResponse
    {
        $secret = config('services.termii.webhook_secret');

        // Without a configured secret there is nothing to verify against;
        // the webhook is treated as trusted (local/test setups).
        if (is_string($secret) && $secret !== '') {
            $signature = $request->header('X-Termii-Signature');

            abort_unless(
                is_string($signature) && $signature !== ''
                && hash_equals(hash_hmac('sha256', $request->getContent(), $secret), $signature),
                401,
                'Invalid webhook signature.',
            );
        }

        $payload = $request->all();

        $messageId = $payload['message_id'] ?? $payload['id'] ?? null;
        $messageId = is_scalar($messageId) ? substr((string) $messageId, 0, 128) : null;

        $rawStatus = $payload['status'] ?? 'unknown';
        $status = is_string($rawStatus) ? strtolower(substr($rawStatus, 0, 32)) : 'unknown';

        $rawReceiver = $payload['receiver'] ?? $payload['to'] ?? null;
        $receiver = is_scalar($rawReceiver) ? substr((string) $rawReceiver, 0, 64) : null;

        // Never log the raw payload: it may contain message bodies or other PII.
        Log::info('Termii DSR received', [
            'message_id' => $messageId,
            'status' => $status,
            'receiver' => $receiver === null ? null : substr($receiver, -4),
        ]);

        return response()->json([
            'status' => 'acknowledged',
            'message_id' => $messageId,
        ]);
    }
}
