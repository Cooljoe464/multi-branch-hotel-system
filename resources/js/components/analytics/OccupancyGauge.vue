<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { usePage } from '@inertiajs/vue3';
import VueApexCharts from 'vue3-apexcharts';
import ChartCard from '@/components/analytics/ChartCard.vue';
import { useAppearance } from '@/composables/useAppearance';
import { resolveBrandChartColor } from '@/lib/brand-colors';

const props = withDefaults(
    defineProps<{
        occupancyPct: number;
        targetPct?: number;
        occupiedRooms?: number;
        totalRooms?: number;
        height?: number;
    }>(),
    {
        targetPct: 70,
    },
);

const page = usePage();
const { resolvedAppearance } = useAppearance();
const chartKey = ref(0);

const clampedOccupancy = computed(() =>
    Math.max(0, Math.min(100, Number(props.occupancyPct) || 0)),
);

const deltaFromTarget = computed(
    () => clampedOccupancy.value - props.targetPct,
);

const isOnTarget = computed(() => deltaFromTarget.value >= 0);

const gaugeColor = computed(() => {
    const isDark = resolvedAppearance.value === 'dark';
    return resolveBrandChartColor(
        page.props.branding?.primary_color,
        isDark,
        isOnTarget.value ? '#10b981' : '#6366f1',
    );
});

const series = computed(() => [Number(clampedOccupancy.value.toFixed(1))]);

const chartOptions = computed(() => {
    const isDark = resolvedAppearance.value === 'dark';
    const trackColor = isDark
        ? 'rgba(255, 255, 255, 0.08)'
        : 'rgba(15, 23, 42, 0.08)';
    const valueColor = isDark ? '#fafafa' : '#18181b';
    const labelColor = isDark ? '#a1a1aa' : '#71717a';

    return {
        chart: {
            type: 'radialBar' as const,
            background: 'transparent',
            offsetY: 0,
            sparkline: { enabled: true },
        },
        grid: {
            padding: {
                top: -8,
                bottom: -16,
            },
        },
        colors: [gaugeColor.value],
        plotOptions: {
            radialBar: {
                startAngle: -90,
                endAngle: 90,
                hollow: {
                    size: '66%',
                },
                track: {
                    background: trackColor,
                    strokeWidth: '100%',
                    margin: 4,
                },
                dataLabels: {
                    name: {
                        show: true,
                        offsetY: -12,
                        fontSize: '12px',
                        color: labelColor,
                    },
                    value: {
                        offsetY: -2,
                        fontSize: '30px',
                        fontWeight: 700,
                        color: valueColor,
                        formatter: (val: number) => `${val.toFixed(1)}%`,
                    },
                },
            },
        },
        fill: {
            type: 'gradient',
            gradient: {
                shade: isDark ? 'dark' : 'light',
                shadeIntensity: 0.35,
                opacityFrom: 1,
                opacityTo: 0.85,
                stops: [0, 100],
            },
        },
        stroke: {
            lineCap: 'round' as const,
        },
        labels: ['Current Occupancy'],
    };
});

watch(
    () => [props.occupancyPct, props.targetPct, gaugeColor.value],
    () => {
        chartKey.value++;
    },
);
watch(resolvedAppearance, () => {
    chartKey.value++;
});
</script>

<template>
    <ChartCard
        title="Occupancy vs Target"
        :subtitle="`Property benchmark: ${targetPct}%`"
        class="h-full"
    >
        <template #header-action>
            <span
                :class="
                    isOnTarget
                        ? 'border-emerald-500/20 bg-emerald-500/10 text-emerald-600 dark:text-emerald-400'
                        : 'border-amber-500/20 bg-amber-500/10 text-amber-600 dark:text-amber-400'
                "
                class="inline-flex items-center rounded-full border px-2.5 py-0.5 text-xs font-medium tabular-nums"
            >
                {{ deltaFromTarget >= 0 ? '+' : ''
                }}{{ deltaFromTarget.toFixed(1) }}% vs target
            </span>
        </template>

        <div
            class="flex h-full flex-col items-center justify-between gap-4 pt-2"
        >
            <div
                class="flex w-full max-w-[300px] flex-1 items-center justify-center"
            >
                <VueApexCharts
                    :key="chartKey"
                    type="radialBar"
                    :height="height || 230"
                    :options="chartOptions"
                    :series="series"
                />
            </div>

            <div
                class="border-border/60 bg-muted/30 grid w-full grid-cols-3 divide-x rounded-lg border text-center"
            >
                <div class="px-3 py-2.5">
                    <p class="text-muted-foreground text-[11px]">Current</p>
                    <p
                        class="text-foreground text-sm font-semibold tabular-nums"
                    >
                        {{ clampedOccupancy.toFixed(1) }}%
                    </p>
                </div>
                <div class="px-3 py-2.5">
                    <p class="text-muted-foreground text-[11px]">Target</p>
                    <p
                        class="text-foreground text-sm font-semibold tabular-nums"
                    >
                        {{ targetPct }}%
                    </p>
                </div>
                <div class="px-3 py-2.5">
                    <p class="text-muted-foreground text-[11px]">
                        {{ totalRooms ? 'Occupied' : 'Status' }}
                    </p>
                    <p
                        class="text-foreground text-sm font-semibold tabular-nums"
                    >
                        <template v-if="totalRooms">
                            {{ occupiedRooms ?? 0 }}/{{ totalRooms }}
                        </template>
                        <template v-else>
                            {{ isOnTarget ? 'On Track' : 'Below' }}
                        </template>
                    </p>
                </div>
            </div>
        </div>
    </ChartCard>
</template>
