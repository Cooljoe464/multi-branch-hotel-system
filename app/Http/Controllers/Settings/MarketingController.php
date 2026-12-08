<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateMarketingSettingsRequest;
use App\Models\MarketingSetting;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class MarketingController extends Controller
{
    public function edit(): Response
    {
        $settings = MarketingSetting::instance();

        return Inertia::render('settings/Marketing', [
            'settings' => [
                'tagline' => $settings->tagline,
                'sales_email' => $settings->sales_email,
                'sales_phone' => $settings->sales_phone,
                'whatsapp_number' => $settings->whatsapp_number,
                'demo_notification_email' => $settings->demo_notification_email,
                'support_hours' => $settings->support_hours,
                'legal_entity_name' => $settings->legal_entity_name,
                'office_address' => $settings->office_address,
                'social_links' => $settings->social_links ?? [],
                'ga4_measurement_id' => $settings->ga4_measurement_id,
                'annual_discount_percent' => $settings->annual_discount_percent,
                'wordmark_light_url' => $settings->wordmark_light_url,
                'wordmark_dark_url' => $settings->wordmark_dark_url,
                'og_image_url' => $settings->og_image_url,
            ],
        ]);
    }

    public function update(UpdateMarketingSettingsRequest $request): RedirectResponse
    {
        $settings = MarketingSetting::instance();

        $settings->update($request->safe()->except([
            'wordmark_light',
            'wordmark_dark',
            'og_image',
        ]));

        if ($request->hasFile('wordmark_light')) {
            $settings->setWordmark($request->file('wordmark_light'), 'light');
        }

        if ($request->hasFile('wordmark_dark')) {
            $settings->setWordmark($request->file('wordmark_dark'), 'dark');
        }

        if ($request->hasFile('og_image')) {
            $settings->setOgImage($request->file('og_image'));
        }

        return $this->flashSuccess('Marketing settings updated successfully.');
    }

    public function destroyWordmark(string $variant): RedirectResponse
    {
        abort_unless(in_array($variant, ['light', 'dark'], true), 404);

        MarketingSetting::instance()->deleteWordmark($variant);

        return $this->flashSuccess('Wordmark removed.');
    }

    public function destroyOgImage(): RedirectResponse
    {
        MarketingSetting::instance()->deleteOgImage();

        return $this->flashSuccess('Social image removed.');
    }
}
