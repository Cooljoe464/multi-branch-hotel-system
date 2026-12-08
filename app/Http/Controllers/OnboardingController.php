<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Platform\ApprovalService;
use App\Services\Platform\PlatformAuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class OnboardingController extends Controller
{
    /**
     * Document checklist a prospective property must supply before the
     * platform owner can approve the subscription. Captured files are stored
     * on the configured R2 bucket during the onboarding submission.
     *
     * @var list<array{key: string, label: string, required: bool}>
     */
    public const DOCUMENT_CHECKLIST = [
        ['key' => 'incorporation_certificate', 'label' => 'Certificate of incorporation / business registration', 'required' => true],
        ['key' => 'tax_identification_certificate', 'label' => 'Tax identification certificate', 'required' => true],
        ['key' => 'proof_of_address', 'label' => 'Proof of address', 'required' => true],
        ['key' => 'signatory_government_id', 'label' => 'Signatory government ID', 'required' => true],
        ['key' => 'bank_verification', 'label' => 'Bank verification / payout letter', 'required' => true],
        ['key' => 'operating_licence', 'label' => 'Operating licence', 'required' => false],
    ];

    public function __construct(
        private readonly ApprovalService $approvals,
        private readonly PlatformAuditLogger $audit,
    ) {}

    public function show(Request $request): Response
    {
        $branch = $this->branchForOnboarding($request);

        return Inertia::render('onboarding/Details', [
            'tenant' => [
                'id' => $branch->tenant_id,
                'name' => $branch->tenant->name,
            ],
            'documents' => self::DOCUMENT_CHECKLIST,
            'turnstile' => ['site_key' => (string) config('services.turnstile.site_key')],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $this->currentUser($request);
        $branch = $this->branchForOnboarding($request);
        $tenant = $branch->tenant;

        $validated = $request->validate([
            'details' => ['required', 'array'],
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
            'documents' => ['nullable', 'array'],
            'documents.*' => ['file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
            'turnstile_token' => ['required', 'string', 'max:2048'],
        ]);

        $turnstile = Http::asForm()->timeout(10)->post('https://api.cloudflare.com/client/v4/siteverify', [
            'secret' => config('services.turnstile.secret'),
            'response' => $validated['turnstile_token'],
            'remoteip' => $request->ip(),
        ]);

        if ($turnstile->failed() || ($turnstile->json('success') !== true)) {
            return back()->withErrors(['turnstile_token' => 'Human verification failed. Please try again.']);
        }

        $documentRecords = [];

        foreach ($validated['documents'] ?? [] as $document) {
            /** @var UploadedFile $document */
            $extension = $document->getClientOriginalExtension() !== '' ? $document->getClientOriginalExtension() : 'pdf';
            $key = 'onboarding/'.$tenant->id.'/'.Str::uuid().'.'.$extension;

            Storage::disk('r2')->put($key, $document->getContent());

            $documentRecords[] = [
                'key' => $key,
                'size' => $document->getSize(),
            ];
        }

        $approval = $this->approvals->create(
            action: 'tenant.onboarding.submission',
            payload: [
                'details' => $validated['details'],
                'documents' => $documentRecords,
            ],
            requester: $user,
            tenantId: $tenant->id,
            expiresAt: now()->addDays(14),
        );

        $tenant->update(['status' => Tenant::STATUS_PENDING]);

        $this->audit->record(
            actor: $user,
            area: 'onboarding',
            action: 'submitted',
            subjectId: (int) $approval->id,
            tenantId: $tenant->id,
            metadata: [
                'approval_request_id' => $approval->id,
                'documents' => count($documentRecords),
            ],
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Onboarding submitted for review. Provisioning starts once approved.']);

        return redirect()->route('onboarding.show');
    }

    private function branchForOnboarding(Request $request): Branch
    {
        $branch = $request->get('_branch');

        if (! $branch instanceof Branch) {
            $branch = $request->user()?->currentBranch;
        }

        if (! $branch instanceof Branch) {
            abort(404);
        }

        return $branch;
    }

    private function currentUser(Request $request): User
    {
        $user = $request->user();

        if (! $user instanceof User) {
            abort(401);
        }

        return $user;
    }
}
