<?php

namespace App\Http\Controllers\Marketing;

use Inertia\Response;

class LegalController extends MarketingController
{
    public function privacy(): Response
    {
        return $this->legal('marketing/legal/Privacy', 'Privacy policy');
    }

    public function terms(): Response
    {
        return $this->legal('marketing/legal/Terms', 'Terms of service');
    }

    public function dpa(): Response
    {
        return $this->legal('marketing/legal/Dpa', 'Data processing terms');
    }

    private function legal(string $component, string $title): Response
    {
        return $this->page($component, [
            'title' => $title.' — HospitalityOS',
            'description' => $title.' for the HospitalityOS platform.',
        ], [
            'legal' => config('marketing.legal', []),
        ]);
    }
}
