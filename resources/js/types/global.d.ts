import type { Auth } from '@/types/auth';
import type { Navigation } from '@/types/navigation';

// Extend ImportMeta interface for Vite...
declare module 'vite/client' {
    interface ImportMetaEnv {
        readonly VITE_APP_NAME: string;
        [key: string]: string | boolean | undefined;
    }

    interface ImportMeta {
        readonly env: ImportMetaEnv;
        readonly glob: <T>(pattern: string) => Record<string, () => Promise<T>>;
    }
}

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: {
            name: string;
            auth: Auth;
            branding: SharedBranding;
            branch: SharedBranch | null;
            branchContext: SharedBranch | null;
            entitlements: Record<string, boolean | number> | null;
            navigation: Navigation | null;
            sidebarOpen: boolean;
            marketing?: MarketingSharedProps;
            flash?: Record<string, unknown>;
            [key: string]: unknown;
        };
    }
}

type SharedBranch = {
    current: {
        id: number;
        name: string;
        code: string;
        city: string;
        country: string;
        timezone: string;
        currency_code: string;
        currency_symbol: string;
        is_primary: boolean;
        theme: Record<string, unknown>;
    } | null;
    available: {
        id: number;
        name: string;
        code: string;
        city: string;
        country: string;
        currency_code: string;
    }[];
    can_switch: boolean;
};

type SharedBranding = {
    app_name: string;
    logo_url: string | null;
    primary_color: string | null;
    secondary_color: string | null;
    accent_color: string | null;
    welcome_message: string | null;
    footer_text: string | null;
    custom_css: string | null;
    enabled_modules: string[];
    branch_theme: Record<string, string | null>;
};

type MarketingSharedProps = {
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

declare module 'vue' {
    interface ComponentCustomProperties {
        $inertia: typeof Router;
        $page: Page;
        $headManager: ReturnType<typeof createHeadManager>;
    }
}
