import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import { formatCurrency, getCurrencySymbol } from '@/lib/format';

const FALLBACK_CODE = 'NGN';

/**
 * Resolves the active branch's currency for display.
 *
 * Centralises the shared `branch.current` lookup that was previously
 * duplicated (and `as any`-cast) across page components.
 */
export function useCurrency(fallbackSymbol = '₦') {
    const page = usePage();

    const code = computed(
        () =>
            (page.props.branchContext ?? page.props.branch)?.current
                ?.currency_code || FALLBACK_CODE,
    );

    const symbol = computed(
        () =>
            (page.props.branchContext ?? page.props.branch)?.current
                ?.currency_symbol ||
            getCurrencySymbol(code.value) ||
            fallbackSymbol,
    );

    /**
     * Resolves the symbol for an explicit currency code, falling back to the
     * active branch's symbol.
     */
    const symbolFor = (currencyCode?: string | null): string =>
        currencyCode
            ? getCurrencySymbol(currencyCode) || symbol.value
            : symbol.value;

    /** Formats an amount expressed in minor units (kobo/cents). */
    const format = (minor: number, decimals = 2): string =>
        formatCurrency(minor, symbolFor(code.value), decimals);

    return { code, symbol, symbolFor, format };
}
