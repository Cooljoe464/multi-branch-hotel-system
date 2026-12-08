<?php

namespace App\Http\Controllers\Marketing;

use Inertia\Response;

class HomeController extends MarketingController
{
    public function __invoke(): Response
    {
        return $this->page(
            'marketing/Home',
            [
                'json_ld' => $this->content->homeJsonLd(),
            ],
            [
                'home' => $this->content->home(),
            ],
        );
    }
}
