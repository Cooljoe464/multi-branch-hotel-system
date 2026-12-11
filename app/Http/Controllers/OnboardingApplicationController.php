<?php

namespace App\Http\Controllers;

use App\Models\OnboardingApplication;
use App\Notifications\OnboardingApplicationInvite;
use App\Notifications\OnboardingSubmitted;
use App\Services\Platform\ApprovalService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class OnboardingApplicationController extends Controller
{
    public function __construct(
        private readonly ApprovalService $approvals,
    ) {}

    public function index(): Response
    {
        return Inertia::render('onboarding/Request', [
            'turnstile' => ['site_key' => (string) config('services.turnstile.site_key')],
        ]);
    }

    public function request(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'string', 'lowercase', 'email:rfc', 'max:190'],
            'turnstile_token' => ['required', 'string', 'max:2048'],
        ]);

        if (! $this->turnstileOk((string) $validated['turnstile_token'])) {
            return redirect()->to(route('onboarding.apply'))->withErrors(['turnstile_token' => 'Human verification failed. Please try again.']);
        }

        $email = strtolower(trim((string) $validated['email']));

        $token = (string) Str::uuid();
        $tokenHash = hash('sha256', $token);
        $expiresAt = Carbon::now()->addDays(14);

        $application = OnboardingApplication::query()->where('email', $email)->first();

        if ($application === null) {
            $application = OnboardingApplication::create([
                'email' => $email,
                'token_hash' => $tokenHash,
                'token_expires_at' => $expiresAt,
                'status' => OnboardingApplication::STATUS_INVITED,
            ]);
        } elseif ($application->status === OnboardingApplication::STATUS_INVITED) {
            $application->update(['token_hash' => $tokenHash, 'token_expires_at' => $expiresAt]);
        } else {
            return redirect()->to(route('onboarding.apply'))->withErrors(['email' => 'An application is already in progress for this email.']);
        }

        Notification::route('mail', $email)
            ->notify(new OnboardingApplicationInvite($application, $token, $expiresAt));

        return redirect()->to(route('onboarding.apply.token.status', ['token' => $token]));
    }

    public function show(Request $request, string $token): Response
    {
        $application = $this->findApplication($token);

        if ($application === null) {
            return Inertia::render('onboarding/Status', [
                'token' => $token,
                'application' => null,
                'error' => 'This invitation link is invalid or has expired.',
            ]);
        }

        if ($application->isExpired()) {
            $application->forceFill(['status' => OnboardingApplication::STATUS_EXPIRED])->save();

            return Inertia::render('onboarding/Status', [
                'token' => $token,
                'application' => null,
                'error' => 'This invitation link has expired. Please request a new one.',
            ]);
        }

        $props = [
            'token' => $token,
            'error' => null,
            'turnstile' => ['site_key' => (string) config('services.turnstile.site_key')],
            'documents' => $this->documentChecklist(),
        ];

        $props['application'] = $this->statusPayload($application, $token);

        return Inertia::render('onboarding/Status', $props);
    }

    public function submit(Request $request, string $token): RedirectResponse
    {
        $application = $this->findApplication($token);

        if ($application === null) {
            return redirect()->to(route('onboarding.apply'))->withErrors(['token' => 'This invitation link is invalid or has expired.']);
        }

        if ($application->status !== OnboardingApplication::STATUS_INVITED || $application->isExpired()) {
            return redirect()->to(route('onboarding.apply'))->withErrors(['token' => 'This invitation link is no longer valid.']);
        }

        $validated = $request->validate($this->submissionRules());

        if (! $this->turnstileOk((string) $validated['turnstile_token'])) {
            return back()->withErrors(['turnstile_token' => 'Human verification failed. Please try again.']);
        }

        $details = $validated['details'];

        $documents = [];

        foreach ($this->documentChecklist() as $document) {
            $file = $validated['documents'][$document['key']] ?? null;

            if (! $file instanceof UploadedFile) {
                if ($document['required']) {
                    return back()->withErrors(['documents' => 'The '.$document['label'].' document is required before submission.'])->setStatusCode(422);
                }

                continue;
            }

            $key = 'onboarding/'.$application->id.'/'.Str::uuid().'.'.$file->getClientOriginalExtension();

            Storage::disk('r2')->put($key, $file->getContent());

            $documents[$document['key']] = ['key' => $key, 'size' => $file->getSize()];
        }

        $approval = $this->approvals->create(
            action: 'tenant.onboarding.submission',
            payload: [
                'details' => $details,
                'documents' => array_values($documents),
            ],
            requester: null,
            tenantId: null,
            expiresAt: Carbon::now()->addDays(14),
        );

        $approval->onboarding_application_id = $application->id;
        $approval->save();

        $application->update([
            'status' => OnboardingApplication::STATUS_SUBMITTED,
            'details' => $details,
            'hotel_name' => $application->hotel_name ?? (string) ($details['legal_name'] ?? $details['name'] ?? null),
            'branch_name' => $application->branch_name ?? (string) ($details['name'] ?? $application->hotel_name ?? 'Branch'),
            'documents' => array_values($documents),
            'approval_request_id' => $approval->id,
            'submitted_at' => Carbon::now(),
        ]);

        Notification::route('mail', $application->email)
            ->notify(new OnboardingSubmitted($application->fresh(), $approval, Carbon::now()->addDays(14)));

        return redirect()->to(route('onboarding.apply.token.status', ['token' => $token]));
    }

    public function status(Request $request, string $token): Response
    {
        $application = $this->findApplication($token);

        if ($application === null) {
            return Inertia::render('onboarding/Status', [
                'token' => $token,
                'application' => null,
                'error' => 'This invitation link is invalid or has expired.',
            ]);
        }

        return Inertia::render('onboarding/Status', [
            'token' => $token,
            'application' => $this->statusPayload($application, $token),
            'error' => null,
            'turnstile' => ['site_key' => (string) config('services.turnstile.site_key')],
            'documents' => $this->documentChecklist(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function submissionRules(): array
    {
        $fileRules = ['file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'];

        return [
            'details' => ['required', 'array'],
            'hotel_name' => ['nullable', 'string', 'max:255'],
            'branch_name' => ['nullable', 'string', 'max:255'],
            'details.name' => ['required', 'string', 'max:255'],
            'details.legal_name' => ['required', 'string', 'max:255'],
            'details.business_type' => ['required', 'string', 'max:255'],
            'details.registration_number' => ['nullable', 'string', 'max:100'],
            'details.tax_number' => ['nullable', 'string', 'max:100'],
            'details.address' => ['required', 'string', 'max:500'],
            'details.city' => ['required', 'string', 'max:255'],
            'details.state' => ['nullable', 'string', 'max:255'],
            'details.country' => ['required', 'string', 'size:2'],
            'details.postal_code' => ['nullable', 'string', 'max:20'],
            'details.phone' => ['nullable', 'string', 'max:50'],
            'details.email' => ['nullable', 'string', 'email', 'max:255'],
            'details.website' => ['nullable', 'string', 'max:255'],
            'details.business_description' => ['nullable', 'string', 'max:5000'],
            'details.years_in_operation' => ['nullable', 'integer', 'min:0', 'max:200'],
            'details.room_count_estimate' => ['nullable', 'integer', 'min:0', 'max:10000'],
            'details.timezone' => ['required', 'string', 'max:64'],
            'details.currency_code' => ['required', 'string', 'size:3'],
            'details.currency_symbol' => ['required', 'string', 'max:8'],
            'details.tax_rate' => ['required', 'numeric', 'min:0', 'max:100'],
            'details.tax_label' => ['required', 'string', 'max:64'],
            'details.locale' => ['required', 'string', 'max:16'],
            'documents' => ['required', 'array'],
            'documents.incorporation_certificate' => ['required', 'file', ...$fileRules],
            'documents.tax_identification_certificate' => ['required', 'file', ...$fileRules],
            'documents.proof_of_address' => ['required', 'file', ...$fileRules],
            'documents.signatory_government_id' => ['required', 'file', ...$fileRules],
            'documents.bank_verification' => ['required', 'file', ...$fileRules],
            'documents.operating_licence' => ['nullable', 'file', ...$fileRules],
            'turnstile_token' => ['required', 'string', 'max:2048'],
        ];
    }

    /**
     * @return array{token: string, email: string, status: string, expires_at: string|null, submitted_at: string|null, decision_note: string|null}
     */
    private function statusPayload(OnboardingApplication $application, string $token): array
    {
        return [
            'token' => $token,
            'email' => $application->email,
            'status' => $application->status,
            'expires_at' => $application->token_expires_at?->toIso8601String(),
            'submitted_at' => $application->submitted_at?->toIso8601String(),
            'decision_note' => $application->decision_note,
        ];
    }

    /**
     * @return list<array{key: string, label: string, required: bool}>
     */
    private function documentChecklist(): array
    {
        return [
            ['key' => 'incorporation_certificate', 'label' => 'Certificate of incorporation / business registration', 'required' => true],
            ['key' => 'tax_identification_certificate', 'label' => 'Tax identification certificate', 'required' => true],
            ['key' => 'proof_of_address', 'label' => 'Proof of address', 'required' => true],
            ['key' => 'signatory_government_id', 'label' => 'Signatory government ID', 'required' => true],
            ['key' => 'bank_verification', 'label' => 'Bank verification / payout letter', 'required' => true],
            ['key' => 'operating_licence', 'label' => 'Operating licence', 'required' => false],
        ];
    }

    private function turnstileOk(string $token): bool
    {
        $response = Http::asForm()->timeout(10)->post('https://api.cloudflare.com/client/v4/siteverify', [
            'secret' => (string) config('services.turnstile.secret'),
            'response' => $token,
            'remoteip' => request()?->ip(),
        ]);

        return ! $response->failed() && (bool) $response->json('success');
    }

    private function findApplication(string $token): ?OnboardingApplication
    {
        $hash = hash('sha256', $token);

        if (DB::connection()->getDriverName() !== 'pgsql') {
            return OnboardingApplication::query()->where('token_hash', $hash)->first();
        }

        return DB::transaction(function () use ($hash): ?OnboardingApplication {
            DB::connection()->select('select set_config(?, ?, true)', ['app.onboarding_token', $hash]);

            return OnboardingApplication::query()->where('token_hash', $hash)->first();
        });
    }
}
