<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateSitemapSettingsRequest;
use App\Models\SitemapSetting;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class SitemapController extends Controller
{
    public function edit(): Response
    {
        $settings = SitemapSetting::instance();

        $entries = collect($settings->resolvedEntries())
            ->map(fn (array $entry, string $route): array => [
                'route' => $route,
                ...$entry,
            ])
            ->values()
            ->all();

        return Inertia::render('settings/Sitemap', [
            'settings' => [
                'is_enabled' => $settings->is_enabled,
                'entries' => $entries,
                'extra_urls' => array_values($settings->extra_urls ?? []),
            ],
            'changefreqs' => SitemapSetting::CHANGEFREQS,
            'sitemapUrl' => route('sitemap'),
        ]);
    }

    public function update(UpdateSitemapSettingsRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $settings = SitemapSetting::instance();

        $entries = [];

        foreach (SitemapSetting::DEFAULT_ENTRIES as $route => $defaults) {
            $submitted = $validated['entries'][$route] ?? null;

            $entries[$route] = [
                'enabled' => (bool) ($submitted['enabled'] ?? false),
                'priority' => (string) ($submitted['priority'] ?? $defaults['priority']),
                'changefreq' => (string) ($submitted['changefreq'] ?? $defaults['changefreq']),
            ];
        }

        $settings->update([
            'is_enabled' => (bool) $validated['is_enabled'],
            'entries' => $entries,
            'extra_urls' => array_values($validated['extra_urls'] ?? []),
        ]);

        return $this->flashSuccess('Sitemap settings updated successfully.');
    }
}
