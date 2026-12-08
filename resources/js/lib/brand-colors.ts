/**
 * Brand-aware color utilities for Command Center charts.
 * Ensures custom tenant primary colors remain legible on both light and dark surfaces.
 */

const DEFAULT_LIGHT_PRIMARY = '#6366f1'; // Indigo 500
const DEFAULT_DARK_PRIMARY = '#818cf8'; // Indigo 400
const DEFAULT_SECONDARY = '#10b981'; // Emerald 500
const DEFAULT_ACCENT = '#f59e0b'; // Amber 500
const DEFAULT_MUTED = '#a78bfa'; // Violet 400

function parseHexColor(hex: string): [number, number, number] | null {
    const cleaned = hex.trim().replace(/^#/, '');
    if (/^[0-9a-fA-F]{3}$/.test(cleaned)) {
        const r = parseInt(cleaned[0] + cleaned[0], 16);
        const g = parseInt(cleaned[1] + cleaned[1], 16);
        const b = parseInt(cleaned[2] + cleaned[2], 16);
        return [r, g, b];
    }
    if (/^[0-9a-fA-F]{6}$/.test(cleaned)) {
        const r = parseInt(cleaned.slice(0, 2), 16);
        const g = parseInt(cleaned.slice(2, 4), 16);
        const b = parseInt(cleaned.slice(4, 6), 16);
        return [r, g, b];
    }
    return null;
}

function getRelativeLuminance([r, g, b]: [number, number, number]): number {
    const [rs, gs, bs] = [r, g, b].map((c) => {
        const s = c / 255;
        return s <= 0.03928 ? s / 12.92 : Math.pow((s + 0.055) / 1.055, 2.4);
    });
    return 0.2126 * rs + 0.7152 * gs + 0.0722 * bs;
}

/**
 * Resolve a readable chart primary color from tenant branding.
 * Falls back to Indigo/Emerald when the brand color is missing, invalid,
 * too bright for light mode, or too dark for dark mode.
 */
export function resolveBrandChartColor(
    primaryColor: string | null | undefined,
    isDark: boolean,
    fallback?: string,
): string {
    const safeFallback =
        fallback ?? (isDark ? DEFAULT_DARK_PRIMARY : DEFAULT_LIGHT_PRIMARY);

    if (!primaryColor) {
        return safeFallback;
    }

    const rgb = parseHexColor(primaryColor);
    if (!rgb) {
        return safeFallback;
    }

    const luminance = getRelativeLuminance(rgb);

    // Too light/washed out on light card backgrounds
    if (!isDark && luminance > 0.72) {
        return safeFallback;
    }

    // Too dark/low-contrast on dark card backgrounds
    if (isDark && luminance < 0.14) {
        return safeFallback;
    }

    return primaryColor.startsWith('#') ? primaryColor : `#${primaryColor}`;
}

export function getCommandCenterPalette(
    primaryColor: string | null | undefined,
    isDark: boolean,
) {
    return {
        primary: resolveBrandChartColor(primaryColor, isDark),
        secondary: DEFAULT_SECONDARY,
        accent: DEFAULT_ACCENT,
        muted: DEFAULT_MUTED,
    };
}
