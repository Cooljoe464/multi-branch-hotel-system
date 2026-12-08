const CONSENT_KEY = 'hospitalityos.analytics-consent';

export type ConsentChoice = 'granted' | 'denied';

type Gtag = (...args: unknown[]) => void;

declare global {
    interface Window {
        dataLayer?: unknown[];
        gtag?: Gtag;
    }
}

let measurementId: string | null = null;
let loaded = false;

export function getConsent(): ConsentChoice | null {
    if (typeof window === 'undefined') {
        return null;
    }

    const stored = window.localStorage.getItem(CONSENT_KEY);

    return stored === 'granted' || stored === 'denied' ? stored : null;
}

export function setConsent(choice: ConsentChoice): void {
    if (typeof window === 'undefined') {
        return;
    }

    window.localStorage.setItem(CONSENT_KEY, choice);

    if (choice === 'granted') {
        loadGa4();
    } else if (window.gtag) {
        window.gtag('consent', 'update', {
            ad_storage: 'denied',
            ad_user_data: 'denied',
            ad_personalization: 'denied',
            analytics_storage: 'denied',
        });
    }

    window.dispatchEvent(
        new CustomEvent('analytics-consent', { detail: choice }),
    );
}

export function initAnalytics(id?: string | null): void {
    if (typeof window === 'undefined' || !id) {
        return;
    }

    measurementId = id;
    window.dataLayer = window.dataLayer ?? [];
    window.gtag =
        window.gtag ??
        function gtag(...args: unknown[]) {
            window.dataLayer?.push(args);
        };

    window.gtag('consent', 'default', {
        ad_storage: 'denied',
        ad_user_data: 'denied',
        ad_personalization: 'denied',
        analytics_storage: 'denied',
    });

    if (getConsent() === 'granted') {
        loadGa4();
    }
}

function loadGa4(): void {
    if (loaded || !measurementId || typeof document === 'undefined') {
        return;
    }

    loaded = true;

    const script = document.createElement('script');
    script.async = true;
    script.src = `https://www.googletagmanager.com/gtag/js?id=${measurementId}`;
    document.head.appendChild(script);

    window.gtag?.('js', new Date());
    window.gtag?.('consent', 'update', {
        ad_storage: 'denied',
        ad_user_data: 'denied',
        ad_personalization: 'denied',
        analytics_storage: 'granted',
    });
    window.gtag?.('config', measurementId, { send_page_view: false });
}

export function trackEvent(
    name: string,
    params: Record<string, unknown> = {},
): void {
    if (getConsent() !== 'granted' || !window.gtag) {
        return;
    }

    window.gtag('event', name, params);
}

const PUBLIC_PATHS = ['/', '/pricing', '/security', '/contact'];

export function isPublicPath(path: string): boolean {
    const clean = path.split('?')[0] ?? path;

    return PUBLIC_PATHS.includes(clean) || clean.startsWith('/legal/');
}

export function trackPageView(path: string): void {
    if (!isPublicPath(path)) {
        return;
    }

    trackEvent('page_view', {
        page_path: path,
        page_location: window.location.href,
        page_title: document.title,
    });
}

export function openConsentSettings(): void {
    window.dispatchEvent(new CustomEvent('open-consent'));
}
