<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { usePage } from '@inertiajs/vue3';
import VueApexCharts from 'vue3-apexcharts';
import ChartCard from '@/components/analytics/ChartCard.vue';
import { useAppearance } from '@/composables/useAppearance';
import { getCommandCenterPalette } from '@/lib/brand-colors';
import { formatDateShort } from '@/lib/dates';
import { formatCurrency } from '@/lib/format';

const props = defineProps<{
    data: Array<{
        date: string;
        room_revenue: number;
        tax: number;
        other_charges: number;
        net_revenue: number;
    }>;
    height?: number;
    currencySymbol?: string;
}>();

const page = usePage();
const { resolvedAppearance } = useAppearance();
const chartKey = ref(0);

const palette = computed(() =>
    getCommandCenterPalette(
        page.props.branding?.primary_color,
        resolvedAppearance.value === 'dark',
    ),
);

const chartOptions = computed(() => {
    const isDark = resolvedAppearance.value === 'dark';
    const textColor = isDark ? '#a1a1aa' : '#9ca3af';
    const gridColor = isDark
        ? 'rgba(255,255,255,0.06)'
        : 'rgba(156,163,175,0.15)';

    return {
        chart: {
            type: 'area' as const,
            toolbar: { show: false },
            background: 'transparent',
        },
        colors: [
            palette.value.secondary,
            palette.value.primary,
            palette.value.accent,
        ],
        dataLabels: { enabled: false },
        stroke: { curve: 'smooth' as const, width: 2 },
        fill: {
            type: 'gradient' as const,
            gradient: {
                shadeIntensity: 1,
                opacityFrom: 0.3,
                opacityTo: 0.05,
            },
        },
        grid: {
            borderColor: gridColor,
            strokeDashArray: 3,
        },
        xaxis: {
            categories: props.data.map((d) => formatDateShort(d.date)),
            tickAmount: 7,
            labels: {
                style: { colors: textColor, fontSize: '11px' },
                rotate: 0,
                hideOverlappingLabels: true,
            },
            axisBorder: { show: false },
            axisTicks: { show: false },
        },
        yaxis: {
            labels: {
                style: { colors: textColor },
                formatter: (val: number) =>
                    formatCurrency(val, props.currencySymbol ?? '₦'),
            },
        },
        tooltip: {
            theme: (isDark ? 'dark' : 'light') as 'dark' | 'light',
            y: {
                formatter: (val: number) =>
                    formatCurrency(val, props.currencySymbol ?? '₦'),
            },
        },
        legend: {
            position: 'bottom' as const,
            labels: { colors: textColor },
        },
    };
});

const series = computed(() => [
    {
        name: 'Room Revenue',
        data: props.data.map((d) => d.room_revenue),
    },
    {
        name: 'Net Revenue',
        data: props.data.map((d) => d.net_revenue),
    },
    {
        name: 'Tax',
        data: props.data.map((d) => d.tax),
    },
]);

watch(
    () => [props.data, palette.value.primary],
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
        title="Revenue Trend"
        subtitle="Daily room, net, and tax revenue"
    >
        <VueApexCharts
            :key="chartKey"
            type="area"
            :height="height || 320"
            :options="chartOptions"
            :series="series"
        />
    </ChartCard>
</template>
