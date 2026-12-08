<?php

namespace App\Http\Controllers\Marketing;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreDemoRequest;
use App\Models\DemoRequest;
use App\Models\MarketingSetting;
use App\Notifications\DemoRequestReceived;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Throwable;

class DemoRequestController extends Controller
{
    public function store(StoreDemoRequest $request): RedirectResponse
    {
        $data = $request->validated();
        unset($data['website'], $data['started_at'], $data['turnstile_token']);

        $turnstile = Http::asForm()->timeout(10)->post('https://api.cloudflare.com/client/v4/siteverify', [
            'secret' => config('services.turnstile.secret'),
            'response' => (string) $request->input('turnstile_token'),
            'remoteip' => $request->ip(),
        ]);

        if ($turnstile->failed() || ($turnstile->json('success') !== true)) {
            return back()->withErrors(['turnstile_token' => 'Human verification failed. Please try again.']);
        }

        $demoRequest = DemoRequest::create([
            ...$data,
            'source' => 'website',
            'status' => DemoRequest::STATUS_NEW,
            'ip_address' => $request->ip(),
            'user_agent' => Str::limit((string) $request->userAgent(), 500, ''),
        ]);

        $recipient = MarketingSetting::instance()->demo_notification_email
            ?: config('mail.from.address');

        if (is_string($recipient) && $recipient !== '') {
            try {
                Notification::route('mail', $recipient)
                    ->notify(new DemoRequestReceived($demoRequest));
            } catch (Throwable $exception) {
                // A mail outage must not lose a captured lead.
                report($exception);
            }
        }

        Inertia::flash('demo_submitted', true);

        return redirect()->route('marketing.contact');
    }
}
