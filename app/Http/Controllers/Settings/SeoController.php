<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateSeoSettingsRequest;
use App\Models\MarketingSetting;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class SeoController extends Controller
{
    public function edit(): Response
    {
        $settings = MarketingSetting::instance();

        return Inertia::render('settings/Seo', [
            'settings' => [
                'seo_title' => $settings->seo_title,
                'seo_description' => $settings->seo_description,
                'seo_keywords' => $settings->seo_keywords,
                'seo_robots' => $settings->seo_robots ?: 'index,follow',
                'google_site_verification' => $settings->google_site_verification,
            ],
            'robotsOptions' => [
                ['value' => 'index,follow', 'label' => 'Index and follow links'],
                ['value' => 'noindex,follow', 'label' => 'Do not index, follow links'],
                ['value' => 'index,nofollow', 'label' => 'Index, do not follow links'],
                ['value' => 'noindex,nofollow', 'label' => 'Do not index or follow links'],
            ],
        ]);
    }

    public function update(UpdateSeoSettingsRequest $request): RedirectResponse
    {
        MarketingSetting::instance()->update($request->validated());

        return $this->flashSuccess('SEO settings updated successfully.');
    }
}
