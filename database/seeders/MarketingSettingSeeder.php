<?php

namespace Database\Seeders;

use App\Models\MarketingSetting;
use Illuminate\Database\Seeder;

class MarketingSettingSeeder extends Seeder
{
    public function run(): void
    {
        MarketingSetting::query()->firstOrCreate(
            [],
            [
                'tagline' => 'The operating system for multi-property hospitality.',
                'sales_email' => 'sales@hospitalityos.ng',
                'demo_notification_email' => 'sales@hospitalityos.ng',
                'support_hours' => 'Monday to Saturday, 8am – 8pm WAT',
                'legal_entity_name' => 'HospitalityOS',
                'social_links' => [],
                'annual_discount_percent' => (int) config('marketing.annual_discount_percent', 15),
            ],
        );
    }
}
