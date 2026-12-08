<?php

namespace App\Http\Controllers\Marketing;

use App\Models\SitemapSetting;
use Illuminate\Http\Response;

class RobotsController extends MarketingController
{
    public function __invoke(): Response
    {
        $lines = [
            'User-agent: *',
            'Allow: /',
            'Disallow: /dashboard',
            'Disallow: /settings',
            'Disallow: /admin',
            'Disallow: /guest',
            'Disallow: /folios',
            'Disallow: /reservations',
            '',
        ];

        if (SitemapSetting::instance()->is_enabled) {
            $lines[] = 'Sitemap: '.route('sitemap');
            $lines[] = '';
        }

        return response(implode("\n", $lines), 200, [
            'Content-Type' => 'text/plain; charset=UTF-8',
        ]);
    }
}
