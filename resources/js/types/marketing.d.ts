export type MarketingSeo = {
    title: string;
    description: string;
    keywords?: string | null;
    robots?: string | null;
    verification?: string | null;
    canonical: string;
    image: string;
    type?: string;
    json_ld?: Record<string, unknown> | null;
};

export type MarketingSharedProps = {
    brand?: {
        name?: string;
        tagline?: string;
        logo_url?: string | null;
        wordmark_light_url?: string | null;
        wordmark_dark_url?: string | null;
    };
    sales?: Record<string, unknown>;
    ga4_measurement_id?: string | null;
    annual_discount_percent?: number;
    nav?: Array<{
        label: string;
        href?: string;
        route?: string;
    }>;
};

export type MarketingPlan = {
    key: string;
    name: string;
    monthly_price_minor: number;
    annual_price_minor: number;
    annual_monthly_equivalent_minor: number;
    currency: string;
    description: string;
    highlights: string[];
    enterprise: boolean;
};

export type MarketingFaqItem = {
    q: string;
    a: string;
};
