<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import VueApexCharts from 'vue3-apexcharts';
import ChartCard from '@/components/analytics/ChartCard.vue';
import { useAppearance } from '@/composables/useAppearance';
import { resolveBrandChartColor } from '@/lib/brand-colors';

const props = defineProps<{
    tenantCounts: Record<string, number>;
    height?: number;
}>();

const page = usePage();
const { resolvedAppearance } = useAppearance();
const chartKey = ref(0);

const brandPrimary = computed(() =>
    resolveBrandChartColor(
        page.props.branding?.primary_color,
        resolvedAppearance.value === 'dark',
    ),
);

const statusPalette: Record<string, { color: string; dotClass: string }> = {
    active: { color: '#10b981', dotClass: 'bg-emerald-500' },
    trial: { color: '#6366f1', dotClass: 'bg-indigo-500' },
    pending: { color: '#f59e0b', dotClass: 'bg-amber-500' },
    suspended: { color: '#f43f5e', dotClass: 'bg-rose-500' },
    cancelled: { color: '#71717a', dotClass: 'bg-zinc-500' },
};

const fallbackColors = ['#6366f1', '#10b981', '#f59e0b', '#f43f5e', '#71717a'];

const statusItems = computed(() => {
    const entries = Object.entries(props.tenantCounts);
    return entries.map(([status, count], idx) => {
        const key = status.toLowerCase();
        const preset = statusPalette[key];
        const color =
            key === 'trial'
                ? brandPrimary.value
                : (preset?.color ??
                  fallbackColors[idx % fallbackColors.length]);
        const dotClass = preset?.dotClass ?? 'bg-indigo-500';

        return {
            status,
            label: status.replace(/_/g, ' '),
            count: Number(count) || 0,
            color,
            dotClass,
        };
    });
});

const totalTenants = computed(() =>
    statusItems.value.reduce((sum, item) => sum + item.count, 0),
);

const series = computed(() => statusItems.value.map((item) => item.count));

const chartOptions = computed(() => {
    const isDark = resolvedAppearance.value === 'dark';
    const textColor = isDark ? '#a1a1aa' : '#71717a';
    const valueColor = isDark ? '#fafafa' : '#18181b';

    return {
        chart: {
            type: 'donut' as const,
            background: 'transparent',
            sparkline: { enabled: false },
        },
        labels: statusItems.value.map(
            (item) => item.label.charAt(0).toUpperCase() + item.label.slice(1),
        ),
        colors: statusItems.value.map((item) => item.color),
        stroke: {
            show: true,
            width: 2,
            colors: [isDark ? '#18181b' : '#ffffff'],
        },
        dataLabels: { enabled: false },
        legend: { show: false },
        plotOptions: {
            pie: {
                donut: {
                    size: '74%',
                    labels: {
                        show: true,
                        name: {
                            show: true,
                            fontSize: '11px',
                            color: textColor,
                            offsetY: -4,
                        },
                        value: {
                            show: true,
                            fontSize: '22px',
                            fontWeight: 700,
                            color: valueColor,
                            offsetY: 4,
                            formatter: (val: string) =>
                                Number(val).toLocaleString(),
                        },
                        total: {
                            show: true,
                            label: 'Total Tenants',
                            fontSize: '11px',
                            color: textColor,
                            formatter: () =>
                                totalTenants.value.toLocaleString(),
                        },
                    },
                },
            },
        },
        tooltip: {
            theme: (isDark ? 'dark' : 'light') as 'dark' | 'light',
            y: {
                formatter: (val: number) => {
                    const pct =
                        totalTenants.value > 0
                            ? ((val / totalTenants.value) * 100).toFixed(1)
                            : '0.0';
                    return `${val} tenants (${pct}%)`;
                },
            },
        },
    };
});

watch(
    () => [props.tenantCounts, brandPrimary.value],
    () => {
        chartKey.value++;
    },
    { deep: true },
);
watch(resolvedAppearance, () => {
    chartKey.value++;
});
</script>

<template>
    <ChartCard
        title="Tenants by Status"
        subtitle="Lifecycle distribution across the platform"
        class="h-full"
    >
        <template #header-action>
            <span
                class="bg-muted/70 text-muted-foreground border-border/60 rounded-full border px-2.5 py-0.5 text-xs font-medium tabular-nums"
            >
                {{ totalTenants }} total
            </span>
        </template>

        <div
            v-if="statusItems.length === 0"
            class="text-muted-foreground flex h-56 items-center justify-center text-sm"
        >
            No tenant status data available.
        </div>

        <div
            v-else
            class="flex h-full flex-col items-center justify-between gap-4 pt-1"
        >
            <div class="w-full max-w-[215px]">
                <VueApexCharts
                    :key="chartKey"
                    type="donut"
                    :height="height || 205"
                    :options="chartOptions"
                    :series="series"
                />
            </div>

            <div class="grid w-full grid-cols-2 gap-2">
                <Link
                    v-for="item in statusItems"
                    :key="item.status"
                    href="/platform/tenants"
                    class="border-border/50 bg-muted/30 hover:bg-muted/70 flex items-center justify-between rounded-lg border px-2.5 py-2 text-xs transition-colors"
                >
                    <span class="flex items-center gap-2 truncate capitalize">
                        <span
                            :class="item.dotClass"
                            class="size-2 shrink-0 rounded-full"
                        />
                        <span class="text-muted-foreground truncate">{{
                            item.label
                        }}</span>
                    </span>
                    <span
                        class="text-foreground ml-1.5 font-semibold tabular-nums"
                    >
                        {{ item.count }}
                    </span>
                </Link>
            </div>
        </div>
    </ChartCard>
</template>
