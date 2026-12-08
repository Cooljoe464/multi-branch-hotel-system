<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\ChannelProviderModel;
use App\Services\ChannelService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ChannelManagerController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user !== null, 401);

        $providers = ChannelProviderModel::query()
            ->where('branch_id', (int) $user->branch_id)
            ->orderBy('provider')
            ->get()
            ->map(fn (ChannelProviderModel $provider): array => [
                'id' => $provider->id,
                'provider' => $provider->provider,
                'driver' => $provider->settings['driver'] ?? 'log',
                'property_id_external' => $provider->property_id_external,
                'is_active' => $provider->is_active,
                'has_api_key' => filled($provider->api_key),
                'has_api_secret' => filled($provider->api_secret),
                'last_sync_at' => $provider->last_sync_at?->toIso8601String(),
            ])
            ->values();

        return Inertia::render('settings/ChannelManager', [
            'providers' => $providers,
            'drivers' => ChannelService::driverNames(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user !== null, 401);

        $branchId = (int) $user->branch_id;

        $validated = $request->validate([
            'provider' => [
                'required',
                'string',
                'max:50',
                Rule::unique('channel_providers', 'provider')
                    ->where('branch_id', $branchId)
                    ->whereNull('deleted_at'),
            ],
            'driver' => ['required', 'string', Rule::in(ChannelService::driverNames())],
            'property_id_external' => ['nullable', 'string', 'max:120'],
            'api_key' => ['nullable', 'string', 'max:255'],
            'api_secret' => ['nullable', 'string', 'max:255'],
            'is_active' => ['required', 'boolean'],
        ]);

        ChannelProviderModel::create([
            'branch_id' => $branchId,
            'provider' => $validated['provider'],
            'api_key' => $validated['api_key'] ?? null,
            'api_secret' => $validated['api_secret'] ?? null,
            'property_id_external' => $validated['property_id_external'] ?? null,
            'is_active' => (bool) $validated['is_active'],
            'settings' => ['driver' => $validated['driver']],
        ]);

        return $this->flashSuccess("Channel provider {$validated['provider']} created.");
    }

    public function update(Request $request, ChannelProviderModel $channelProvider): RedirectResponse
    {
        $this->ensureProviderAccess($request, $channelProvider);

        $validated = $request->validate([
            'provider' => ['required', 'string', 'max:50'],
            'driver' => ['required', 'string', Rule::in(ChannelService::driverNames())],
            'property_id_external' => ['nullable', 'string', 'max:120'],
            'api_key' => ['nullable', 'string', 'max:255'],
            'api_secret' => ['nullable', 'string', 'max:255'],
            'is_active' => ['required', 'boolean'],
        ]);

        $data = [
            'provider' => $validated['provider'],
            'property_id_external' => $validated['property_id_external'] ?? null,
            'is_active' => (bool) $validated['is_active'],
        ];

        // Blank secret fields mean "leave the stored credential untouched".
        if (filled($validated['api_key'] ?? null)) {
            $data['api_key'] = $validated['api_key'];
        }

        if (filled($validated['api_secret'] ?? null)) {
            $data['api_secret'] = $validated['api_secret'];
        }

        $settings = $channelProvider->settings ?? [];
        $settings['driver'] = $validated['driver'];
        $data['settings'] = $settings;

        $channelProvider->update($data);

        return $this->flashSuccess('Channel settings updated successfully.');
    }

    public function destroy(Request $request, ChannelProviderModel $channelProvider): RedirectResponse
    {
        $this->ensureProviderAccess($request, $channelProvider);

        $channelProvider->delete();

        return $this->flashSuccess('Channel provider removed.');
    }

    private function ensureProviderAccess(Request $request, ChannelProviderModel $provider): void
    {
        $user = $request->user();
        abort_unless($user !== null, 401);

        abort_unless(
            $provider->branch_id === (int) $user->branch_id,
            403,
            'Provider does not belong to this property.',
        );
    }
}
