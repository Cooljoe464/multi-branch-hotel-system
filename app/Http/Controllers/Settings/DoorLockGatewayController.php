<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\DoorLockGateway;
use App\Services\DoorLock\DoorLockService;
use App\Services\EntitlementService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * One door-lock gateway per property. Credentials go to the branch secret
 * store; the page only learns whether each credential is stored.
 */
class DoorLockGatewayController extends Controller
{
    /**
     * @var array<string, string>
     */
    private const PROVIDER_LABELS = [
        'assa_abloy' => 'ASSA ABLOY (VingCard / Visionline)',
        'salto' => 'Salto Systems',
        'duowin' => 'Duowin',
        'dormakaba' => 'dormakaba',
        'ttlock' => 'TTLock',
        'fias' => 'FIAS (TGLock / Adel / VingCard TCP)',
        'lock_sdk' => 'LockSDK V4 / V5 (USB Mifare Encoder)',
        'btlock' => 'BtLock / Adel MF1 DLL (USB Encoder)',
    ];

    public function edit(Request $request): Response
    {
        $branch = $this->branch($request);
        $gateway = DoorLockGateway::forBranch($branch->id)->first();
        $settings = is_array($gateway?->settings) ? $gateway->settings : [];
        $entitlements = app(EntitlementService::class);

        return Inertia::render('settings/DoorLockGateway', [
            'branch' => $branch->only(['id', 'name']),
            'gateway' => $gateway === null ? null : [
                'provider' => $gateway->provider,
                'api_base_url' => $gateway->api_base_url,
                'is_active' => $gateway->is_active,
                'manual_mode' => ($settings['manual_mode'] ?? false) === true,
                'lock_id' => is_string($settings['lock_id'] ?? null) ? $settings['lock_id'] : '',
                'client_id' => $gateway->clientId() ?? '',
                'hotel_id' => is_string($settings['hotel_id'] ?? null) ? $settings['hotel_id'] : '',
                'card_sector' => is_int($settings['card_sector'] ?? null) ? $settings['card_sector'] : 4,
                'card_type' => is_string($settings['card_type'] ?? null) ? $settings['card_type'] : 'mifare_1k',
                'building' => is_string($settings['building'] ?? null) ? $settings['building'] : '01',
                'tower' => is_string($settings['tower'] ?? null) ? $settings['tower'] : '01',
                'has_card_pass' => is_string($settings['card_pass'] ?? null) && $settings['card_pass'] !== '',
                'has_api_key' => $gateway->apiKey() !== null,
                'has_api_secret' => $gateway->apiSecret() !== null,
            ],
            'providers' => collect(DoorLockService::providerKeys())
                ->map(fn (string $key): array => [
                    'key' => $key,
                    'label' => self::PROVIDER_LABELS[$key] ?? $key,
                    'entitled' => $entitlements->allowsForBranch($branch, 'locks.provider.'.$key),
                ])
                ->values(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $branch = $this->branch($request);

        $request->validate([
            'provider' => ['required', Rule::in(DoorLockService::providerKeys())],
            'api_base_url' => [
                'required',
                'string',
                'max:255',
                function (string $attribute, mixed $value, \Closure $fail) use ($request): void {
                    if (! is_string($value) || filter_var($value, FILTER_VALIDATE_URL) === false) {
                        $fail('The door lock gateway URL must be a valid URL.');

                        return;
                    }

                    $parsed = parse_url($value);
                    $scheme = strtolower($parsed['scheme'] ?? '');
                    $host = strtolower($parsed['host'] ?? '');
                    $isLocal = in_array($host, ['localhost', '127.0.0.1', '::1'], true)
                        || str_ends_with($host, '.test')
                        || str_ends_with($host, '.local');

                    if ($request->input('provider') === 'fias' && $scheme === 'tcp' && $host !== '') {
                        return;
                    }

                    if (! in_array($scheme, ['http', 'https'], true)) {
                        $fail('The door lock gateway URL must use HTTPS.');

                        return;
                    }

                    if ($scheme !== 'https' && ! $isLocal) {
                        $fail('The door lock gateway URL must use HTTPS.');
                    }
                },
            ],
            'is_active' => ['nullable', 'boolean'],
            'manual_mode' => ['nullable', 'boolean'],
            'lock_id' => ['nullable', 'string', 'max:128'],
            'client_id' => ['nullable', 'string', 'max:128'],
            'hotel_id' => ['nullable', 'string', 'max:64'],
            'card_sector' => ['nullable', 'integer', 'min:0', 'max:39'],
            'card_type' => ['nullable', Rule::in(['mifare_1k', 'mifare_4k', 'temic'])],
            'building' => ['nullable', 'string', 'max:16'],
            'tower' => ['nullable', 'string', 'max:16'],
            'card_pass' => ['nullable', 'string', 'max:64'],
            'api_key' => ['nullable', 'string', 'max:2048'],
            'api_secret' => ['nullable', 'string', 'max:2048'],
        ]);

        $provider = $request->string('provider')->toString();
        $apiBaseUrl = $request->string('api_base_url')->toString();

        if (! app(EntitlementService::class)->allows($branch->tenant_id, 'locks.provider.'.$provider)) {
            throw ValidationException::withMessages([
                'provider' => 'The subscription does not include this lock provider.',
            ]);
        }

        DB::transaction(function () use ($provider, $apiBaseUrl, $branch, $request): void {
            $gateway = DoorLockGateway::withTrashed()->forBranch($branch->id)->first() ?? new DoorLockGateway(['branch_id' => $branch->id, 'api_key' => '']);

            if ($gateway->trashed()) {
                $gateway->restore();
            }

            $settings = is_array($gateway->settings) ? $gateway->settings : [];
            $settings['manual_mode'] = $request->boolean('manual_mode');
            $settings['lock_id'] = $this->nullableString($request->input('lock_id'));
            $settings['client_id'] = $this->nullableString($request->input('client_id'));

            if ($provider === 'lock_sdk') {
                $settings['hotel_id'] = $this->nullableString($request->input('hotel_id')) ?? ($settings['hotel_id'] ?? '1');
                $settings['card_sector'] = $request->filled('card_sector') ? $request->integer('card_sector') : ($settings['card_sector'] ?? 4);
                $settings['card_type'] = $this->nullableString($request->input('card_type')) ?? ($settings['card_type'] ?? 'mifare_1k');
            }

            if ($provider === 'btlock') {
                $settings['building'] = $this->nullableString($request->input('building')) ?? ($settings['building'] ?? '01');
                $settings['tower'] = $this->nullableString($request->input('tower')) ?? ($settings['tower'] ?? '01');
                $cardPass = $this->nullableString($request->input('card_pass'));
                if ($cardPass !== null) {
                    $settings['card_pass'] = $cardPass;
                }
            }

            $gateway->fill([
                'provider' => $provider,
                'api_base_url' => $apiBaseUrl,
                'is_active' => $request->boolean('is_active', true),
                'settings' => $settings,
            ])->save();

            $apiKey = $this->nullableString($request->input('api_key'));
            if ($apiKey !== null) {
                $gateway->storeApiKey($apiKey, rotate: $gateway->apiKey() !== null);
            }

            $apiSecret = $this->nullableString($request->input('api_secret'));
            if ($apiSecret !== null) {
                $gateway->storeApiSecret($apiSecret, rotate: $gateway->apiSecret() !== null);
            }
        });

        return back()->with('toast', ['type' => 'success', 'message' => 'Door lock gateway saved.']);
    }

    public function destroy(Request $request): RedirectResponse
    {
        $branch = $this->branch($request);

        DoorLockGateway::forBranch($branch->id)->first()?->delete();

        return back()->with('toast', ['type' => 'success', 'message' => 'Door lock gateway removed.']);
    }

    private function branch(Request $request): Branch
    {
        $user = $request->user();
        abort_unless($user !== null, 401);

        $branch = $user->currentBranch;
        abort_unless($branch instanceof Branch, 404);

        return $branch;
    }

    private function nullableString(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }
}
