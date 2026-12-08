<?php

namespace App\Http\Controllers\Marketing;

use Inertia\Response;

class ContactController extends MarketingController
{
    public function __invoke(): Response
    {
        return $this->page(
            'marketing/Contact',
            config('marketing.seo.contact'),
            [
                'plans' => $this->content->plans(),
                'turnstile' => ['site_key' => (string) config('services.turnstile.site_key')],
            ],
        );
    }
}
