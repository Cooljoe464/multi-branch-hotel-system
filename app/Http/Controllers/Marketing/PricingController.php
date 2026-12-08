<?php

namespace App\Http\Controllers\Marketing;

use Inertia\Response;

class PricingController extends MarketingController
{
    public function __invoke(): Response
    {
        return $this->page(
            'marketing/Pricing',
            [
                ...config('marketing.seo.pricing'),
                'json_ld' => $this->content->faqJsonLd(),
            ],
            [
                'plans' => $this->content->plans(),
                'addons' => $this->content->addons(),
                'included' => config('marketing.included', []),
                'faq' => config('marketing.home.faq', []),
            ],
        );
    }
}
