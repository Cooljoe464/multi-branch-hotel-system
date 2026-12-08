<?php

namespace App\Http\Controllers\Marketing;

use Inertia\Response;

class SecurityController extends MarketingController
{
    public function __invoke(): Response
    {
        return $this->page(
            'marketing/Security',
            config('marketing.seo.security'),
            [
                'security' => $this->content->security(),
            ],
        );
    }
}
