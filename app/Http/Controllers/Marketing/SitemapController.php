<?php

namespace App\Http\Controllers\Marketing;

use App\Models\SitemapSetting;
use Illuminate\Http\Response;

class SitemapController extends MarketingController
{
    public function __invoke(): Response
    {
        $settings = SitemapSetting::instance();

        abort_unless($settings->is_enabled, 404);

        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n";
        $xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";

        foreach ($settings->urls() as $url) {
            $xml .= '  <url>'."\n";
            $xml .= '    <loc>'.e($url['loc']).'</loc>'."\n";
            $xml .= '    <lastmod>'.e($url['lastmod']).'</lastmod>'."\n";
            $xml .= '    <changefreq>'.e($url['changefreq']).'</changefreq>'."\n";
            $xml .= '    <priority>'.e($url['priority']).'</priority>'."\n";
            $xml .= '  </url>'."\n";
        }

        $xml .= '</urlset>'."\n";

        return response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }
}
