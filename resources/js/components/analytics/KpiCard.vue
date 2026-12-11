<script setup lang="ts">
import { computed, useId } from 'vue';
import type { HTMLAttributes } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Building2, DollarSign, TrendingUp, BarChart3 } from '@lucide/vue';
import { formatCurrency, formatNumber } from '@/lib/format';
import { useAppearance } from '@/composables/useAppearance';
import { resolveBrandChartColor } from '@/lib/brand-colors';
import { cn } from '@/lib/utils';

const page = usePage();
const { resolvedAppearance } = useAppearance();
const gradientId = useId();

const branch = computed(() => page.props.branch?.current);
const currencySymbol = computed(() => branch.value?.currency_symbol || '₦');
const brandPrimary = computed(() =>
    resolveBrandChartColor(
        page.props.branding?.primary_color,
        resolvedAppearance.value === 'dark',
    ),
);

const props = defineProps<{
    title: string;
    value: string | number;
    subtitle?: string;
    trend?: {
        value: number;
        direction: 'up' | 'down' | 'neutral';
    };
    icon?: string;
    format?: 'currency' | 'percent' | 'number';
    sparkline?: number[];
    sparklineColor?: string;
    class?: HTMLAttributes['class'];
}>();

const iconComponent = computed(() => {
    const map: Record<string, typeof Building2> = {
        '🏨': Building2,
        '💰': DollarSign,
        '📈': TrendingUp,
        '📊': BarChart3,
    };
    return map[props.icon ?? ''] ?? Building2;
});

const formattedValue = computed(() => {
    if (props.format === 'currency') {
        return formatCurrency(Number(props.value), currencySymbol.value, 0);
    }
    if (props.format === 'percent') {
        return `${props.value}%`;
    }
    return formatNumber(Number(props.value));
});

const trendColor = computed(() => {
    if (!props.trend) return '';
    if (props.trend.direction === 'up') {
        return 'text-emerald-600 dark:text-emerald-400 bg-emerald-500/10 border-emerald-500/20';
    }
    if (props.trend.direction === 'down') {
        return 'text-rose-600 dark:text-rose-400 bg-rose-500/10 border-rose-500/20';
    }
    return 'text-muted-foreground bg-muted/60 border-border/60';
});

const trendIcon = computed(() => {
    if (!props.trend) return '';
    if (props.trend.direction === 'up') return '↑';
    if (props.trend.direction === 'down') return '↓';
    return '→';
});

const strokeColor = computed(() => {
    if (props.sparklineColor) return props.sparklineColor;
    if (props.trend?.direction === 'up') return '#10b981';
    if (props.trend?.direction === 'down') return '#f43f5e';
    return brandPrimary.value;
});

const sparklinePaths = computed(() => {
    const values = props.sparkline;
    if (!values || values.length < 2) {
        return null;
    }

    const width = 80;
    const height = 28;
    const pad = 2;
    const min = Math.min(...values);
    const max = Math.max(...values);
    const range = max - min || 1;

    const points = values.map((v, i) => {
        const x = (i / (values.length - 1)) * (width - pad * 2) + pad;
        const y = height - pad - ((v - min) / range) * (height - pad * 2);
        return { x: Number(x.toFixed(2)), y: Number(y.toFixed(2)) };
    });

    const line = points
        .map((p, idx) => `${idx === 0 ? 'M' : 'L'} ${p.x} ${p.y}`)
        .join(' ');
    const area = `${line} L ${points[points.length - 1].x} ${height} L ${points[0].x} ${height} Z`;

    return { line, area, width, height };
});
</script>

<template>
    <Card
        :class="
            cn(
                'border-border/60 bg-card/95 animate-in fade-in slide-in-from-bottom-2 fill-mode-both flex h-full flex-col justify-between gap-2 py-4 shadow-xs backdrop-blur-md transition-all duration-200 hover:scale-[1.015] hover:shadow-md',
                props.class,
            )
        "
    >
        <CardHeader
            class="flex flex-row items-center justify-between space-y-0 px-5 pb-1"
        >
            <CardTitle
                class="text-muted-foreground text-xs font-medium tracking-wide uppercase"
            >
                {{ title }}
            </CardTitle>
            <div
                class="bg-muted/60 border-border/50 flex h-8 w-8 items-center justify-center rounded-lg border"
            >
                <component
                    :is="iconComponent"
                    class="text-muted-foreground h-4 w-4"
                />
            </div>
        </CardHeader>
        <CardContent class="flex flex-1 flex-col justify-between px-5 pt-0">
            <div class="flex items-end justify-between gap-3">
                <div class="min-w-0">
                    <div
                        class="text-foreground truncate text-2xl font-bold tracking-tight tabular-nums"
                    >
                        {{ formattedValue }}
                    </div>
                </div>

                <svg
                    v-if="sparklinePaths"
                    :width="sparklinePaths.width"
                    :height="sparklinePaths.height"
                    :viewBox="`0 0 ${sparklinePaths.width} ${sparklinePaths.height}`"
                    class="pointer-events-none shrink-0 overflow-visible"
                    aria-hidden="true"
                >
                    <defs>
                        <linearGradient
                            :id="`spark-${gradientId}`"
                            x1="0"
                            y1="0"
                            x2="0"
                            y2="1"
                        >
                            <stop
                                offset="0%"
                                :stop-color="strokeColor"
                                stop-opacity="0.28"
                            />
                            <stop
                                offset="100%"
                                :stop-color="strokeColor"
                                stop-opacity="0.0"
                            />
                        </linearGradient>
                    </defs>
                    <path
                        :d="sparklinePaths.area"
                        :fill="`url(#spark-${gradientId})`"
                    />
                    <path
                        :d="sparklinePaths.line"
                        fill="none"
                        :stroke="strokeColor"
                        stroke-width="1.75"
                        stroke-linecap="round"
                        stroke-linejoin="round"
                    />
                </svg>
            </div>

            <div class="mt-3 flex min-h-6 items-center gap-1.5 text-xs">
                <template v-if="trend">
                    <span
                        :class="trendColor"
                        class="inline-flex items-center rounded-full border px-2 py-0.5 font-medium tabular-nums"
                    >
                        {{ trendIcon }} {{ Math.abs(trend.value).toFixed(1) }}%
                    </span>
                    <span class="text-muted-foreground truncate"
                        >vs previous period</span
                    >
                </template>
                <p
                    v-else-if="subtitle"
                    class="text-muted-foreground truncate text-xs"
                >
                    {{ subtitle }}
                </p>
            </div>
        </CardContent>
    </Card>
</template>
