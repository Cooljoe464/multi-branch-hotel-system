<?php

namespace App\Services\Marketing;

use App\Models\Addon;
use App\Models\Branding;
use App\Models\MarketingSetting;
use App\Models\Plan;
use App\Models\PlanPrice;
use App\Models\PlanVersion;
use Illuminate\Support\Carbon;

/**
 * Builds the public marketing payload from platform-owner settings, with
 * config fallbacks so the site is complete before settings are filled in.
 */
class MarketingContentService
{
    public function settings(): MarketingSetting
    {
        return MarketingSetting::instance();
    }

    /**
     * @return array<string, mixed>
     */
    public function shared(): array
    {
        $settings = $this->settings();
        $branding = Branding::instance();

        return [
            'brand' => [
                'name' => config('marketing.brand_name', 'HospitalityOS'),
                'tagline' => $settings->tagline ?: config('marketing.tagline'),
                'logo_url' => $branding->logo_url,
                'wordmark_light_url' => $settings->wordmark_light_url
                    ?: asset('images/marketing/wordmark-light.svg'),
                'wordmark_dark_url' => $settings->wordmark_dark_url
                    ?: asset('images/marketing/wordmark-dark.svg'),
            ],
            'sales' => [
                'email' => $settings->sales_email ?: config('marketing.sales.email'),
                'phone' => $settings->sales_phone ?: config('marketing.sales.phone'),
                'whatsapp' => $settings->whatsapp_number ?: config('marketing.sales.whatsapp'),
                'address' => $settings->office_address ?: config('marketing.sales.address'),
                'legal_entity' => $settings->legal_entity_name ?: config('marketing.sales.legal_entity'),
                'support_hours' => $settings->support_hours ?: config('marketing.sales.support_hours'),
                'social_links' => $settings->social_links ?: [],
            ],
            'ga4_measurement_id' => $settings->ga4_measurement_id ?: config('marketing.ga4_measurement_id'),
            'annual_discount_percent' => (int) ($settings->annual_discount_percent ?: config('marketing.annual_discount_percent', 15)),
            'nav' => config('marketing.nav', []),
        ];
    }

    /**
     * Priced add-ons that sit outside the base plan, monthly and annual.
     *
     * @return list<array{key: string, name: string, description: string|null, monthly_price_minor: int, annual_price_minor: int, currency: string}>
     */
    public function addons(): array
    {
        $discount = (int) ($this->settings()->annual_discount_percent ?: config('marketing.annual_discount_percent', 15));
        $today = Carbon::today()->toDateString();

        return Addon::query()
            ->where('is_active', true)
            ->with(['prices' => fn ($query) => $query
                ->where('status', 'published')
                ->whereDate('effective_from', '<=', $today)
                ->orderByDesc('effective_from')
                ->orderByDesc('id'),
            ])
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->map(function (Addon $addon) use ($discount): array {
                $monthly = $addon->prices->firstWhere('interval', 'monthly');
                $annual = $addon->prices->firstWhere('interval', 'annual');
                $monthlyMinor = (int) ($monthly->amount_minor ?? 0);
                $annualMinor = (int) ($annual->amount_minor
                    ?? round($monthlyMinor * 12 * (1 - $discount / 100)));

                return [
                    'key' => $addon->key,
                    'name' => $addon->name,
                    'description' => $addon->description,
                    'monthly_price_minor' => $monthlyMinor,
                    'annual_price_minor' => $annualMinor,
                    'currency' => (string) ($monthly->currency ?? $annual->currency ?? 'NGN'),
                ];
            })
            ->values()
            ->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function plans(): array
    {
        $discount = (int) $this->settings()->annual_discount_percent;
        $dbPlans = Plan::query()
            ->where('is_active', true)
            ->with([
                'versions' => fn ($query) => $query
                    ->where('status', PlanVersion::STATUS_PUBLISHED)
                    ->orderByDesc('version')
                    ->with(['prices' => fn ($priceQuery) => $priceQuery
                        ->where('status', 'published')
                        ->orderByDesc('effective_from')
                        ->orderByDesc('id'),
                    ]),
            ])
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        if ($dbPlans->isEmpty()) {
            return $this->fallbackPlans($discount);
        }

        $today = Carbon::today()->toDateString();

        /** @var list<array<string, mixed>> $configuredPlans */
        $configuredPlans = config('marketing.plans', []);
        $marketingByKey = collect($configuredPlans)->keyBy('key');
        $plans = [];

        foreach ($dbPlans as $plan) {
            /** @var array<string, mixed> $fallback */
            $fallback = $marketingByKey->get($plan->key, []);
            $publishedVersion = $plan->versions->first();

            $monthlyPrice = $publishedVersion instanceof PlanVersion
                ? $this->effectivePrice($publishedVersion, 'monthly', $today)
                : null;
            $annualPrice = $publishedVersion instanceof PlanVersion
                ? $this->effectivePrice($publishedVersion, 'annual', $today)
                : null;

            $monthly = $monthlyPrice->amount_minor ?? (int) $plan->monthly_price_minor;
            $annual = $annualPrice->amount_minor
                ?? ($plan->annual_price_minor !== null && (int) $plan->annual_price_minor > 0
                    ? (int) $plan->annual_price_minor
                    : ($monthly > 0 ? (int) round($monthly * 12 * (1 - ($discount / 100))) : 0));

            $plans[] = [
                'key' => $plan->key,
                'name' => $plan->name,
                'monthly_price_minor' => $monthly,
                'annual_price_minor' => $annual,
                'annual_monthly_equivalent_minor' => $annual > 0 ? (int) round($annual / 12) : 0,
                'currency' => $monthlyPrice->currency ?? $annualPrice->currency ?? $plan->currency ?? 'NGN',
                'description' => $plan->description ?: ($fallback['description'] ?? ''),
                'highlights' => is_array($plan->highlights) && count($plan->highlights) > 0
                    ? $plan->highlights
                    : ($fallback['highlights'] ?? []),
                'enterprise' => $plan->is_enterprise || (bool) ($fallback['enterprise'] ?? false),
            ];
        }

        return $plans;
    }

    private function effectivePrice(PlanVersion $version, string $interval, string $today): ?PlanPrice
    {
        return $version->prices->first(
            fn (PlanPrice $price): bool => $price->interval === $interval
                && $price->effective_from <= $today
                && ($price->effective_until === null || $price->effective_until >= $today)
        );
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function fallbackPlans(int $discount): array
    {
        $plans = [];

        foreach (config('marketing.plans', []) as $plan) {
            $monthly = (int) $plan['monthly_price_minor'];
            $annual = $monthly > 0
                ? (int) round($monthly * 12 * (1 - ($discount / 100)))
                : 0;

            $plan['annual_price_minor'] = $annual;
            $plan['annual_monthly_equivalent_minor'] = $annual > 0
                ? (int) round($annual / 12)
                : 0;

            $plans[] = $plan;
        }

        return $plans;
    }

    /**
     * @return array<string, mixed>
     */
    public function home(): array
    {
        $home = config('marketing.home', []);
        $home['included'] = config('marketing.included', []);
        $home['plans'] = $this->plans();

        return $home;
    }

    /**
     * @return array<string, mixed>
     */
    public function security(): array
    {
        return config('marketing.security', []);
    }

    /**
     * @param  array<string, mixed>  $page
     * @return array<string, mixed>
     */
    public function seo(array $page): array
    {
        $settings = $this->settings();
        $image = $settings->og_image_url ?: asset(config('marketing.seo.default_image'));

        $siteTitle = $settings->seo_title ?: null;
        $title = $page['title'] ?? $siteTitle ?? config('marketing.seo.home.title');

        if ($siteTitle !== null && ($page['title'] ?? null) !== null) {
            $containsSiteTitle = str_contains((string) $title, (string) $siteTitle);

            if (! $containsSiteTitle) {
                $title = trim($title.' — '.$siteTitle);
            }
        }

        return [
            'title' => $title,
            'description' => $page['description'] ?? $settings->seo_description ?? config('marketing.seo.home.description'),
            'keywords' => $settings->seo_keywords,
            'robots' => $settings->seo_robots ?: 'index,follow',
            'verification' => $settings->google_site_verification,
            'canonical' => url()->current(),
            'image' => $image,
            'type' => $page['type'] ?? 'website',
            'json_ld' => $page['json_ld'] ?? [],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function homeJsonLd(): array
    {
        $shared = $this->shared();
        $brand = $shared['brand'];
        $sales = $shared['sales'];
        $faq = config('marketing.home.faq', []);

        return [
            '@context' => 'https://schema.org',
            '@graph' => [
                [
                    '@type' => 'Organization',
                    'name' => $brand['name'],
                    'url' => url('/'),
                    'description' => config('marketing.seo.home.description'),
                    'email' => $sales['email'],
                    'telephone' => $sales['phone'],
                    'address' => $sales['address'] ? [
                        '@type' => 'PostalAddress',
                        'streetAddress' => $sales['address'],
                    ] : null,
                ],
                [
                    '@type' => 'SoftwareApplication',
                    'name' => $brand['name'],
                    'applicationCategory' => 'BusinessApplication',
                    'operatingSystem' => 'Web',
                    'description' => config('marketing.seo.home.description'),
                    'offers' => array_map(
                        fn (array $plan): array => [
                            '@type' => 'Offer',
                            'name' => $plan['name'],
                            'price' => $plan['monthly_price_minor'] > 0
                                ? (string) ($plan['monthly_price_minor'] / 100)
                                : null,
                            'priceCurrency' => $plan['currency'],
                            'url' => route('marketing.pricing'),
                        ],
                        $this->plans(),
                    ),
                ],
                [
                    '@type' => 'FAQPage',
                    'mainEntity' => array_map(
                        fn (array $item): array => [
                            '@type' => 'Question',
                            'name' => $item['q'],
                            'acceptedAnswer' => [
                                '@type' => 'Answer',
                                'text' => $item['a'],
                            ],
                        ],
                        $faq,
                    ),
                ],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function faqJsonLd(): array
    {
        return [
            '@context' => 'https://schema.org',
            '@type' => 'FAQPage',
            'mainEntity' => array_map(
                fn (array $item): array => [
                    '@type' => 'Question',
                    'name' => $item['q'],
                    'acceptedAnswer' => [
                        '@type' => 'Answer',
                        'text' => $item['a'],
                    ],
                ],
                config('marketing.home.faq', []),
            ),
        ];
    }
}
