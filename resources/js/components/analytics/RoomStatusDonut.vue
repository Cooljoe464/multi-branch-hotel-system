<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import VueApexCharts from 'vue3-apexcharts';
import ChartCard from '@/components/analytics/ChartCard.vue';
import { useAppearance } from '@/composables/useAppearance';

const props = defineProps<{
    counts: {
        available: number;
        occupied: number;
        dirty: number;
        out_of_order: number;
    };
    height?: number;
}>();

const { resolvedAppearance } = useAppearance();
const chartKey = ref(0);

const totalRooms = computed(
    () =>
        props.counts.available +
        props.counts.occupied +
        props.counts.dirty +
        props.counts.out_of_order,
);

const statusItems = computed(() => [
    {
        label: 'Available',
        value: props.counts.available,
        color: '#10b981',
        dotClass: 'bg-emerald-500',
        href: '/rooms?status=available',
    },
    {
        label: 'Occupied',
        value: props.counts.occupied,
        color: '#f43f5e',
        dotClass: 'bg-rose-500',
        href: '/rooms?status=occupied',
    },
    {
        label: 'Needs Cleanup',
        value: props.counts.dirty,
        color: '#f59e0b',
        dotClass: 'bg-amber-500',
        href: '/rooms?status=dirty',
    },
    {
        label: 'Out of Order',
        value: props.counts.out_of_order,
        color: '#71717a',
        dotClass: 'bg-zinc-500',
        href: '/rooms?status=out_of_order',
    },
]);

const series = computed(() => statusItems.value.map((item) => item.value));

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
        labels: statusItems.value.map((item) => item.label),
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
                            label: 'Total Rooms',
                            fontSize: '11px',
                            color: textColor,
                            formatter: () =>
                                totalRooms.value.toLocaleString(),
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
                        totalRooms.value > 0
                            ? ((val / totalRooms.value) * 100).toFixed(1)
                            : '0.0';
                    return `${val} rooms (${pct}%)`;
                },
            },
        },
    };
});

watch(
    () => props.counts,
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
        title="Room Status"
        subtitle="Live inventory distribution"
        class="h-full"
    >
        <template #header-action>
            <span
                class="bg-muted/70 text-muted-foreground border-border/60 rounded-full border px-2.5 py-0.5 text-xs font-medium tabular-nums"
            >
                {{ totalRooms }} total
            </span>
        </template>

        <div class="flex h-full flex-col items-center justify-between gap-4 pt-1">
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
                <a
                    v-for="item in statusItems"
                    :key="item.label"
                    :href="item.href"
                    class="border-border/50 bg-muted/30 hover:bg-muted/70 flex items-center justify-between rounded-lg border px-2.5 py-2 text-xs transition-colors"
                >
                    <span class="flex items-center gap-2 truncate">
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
                        {{ item.value }}
                    </span>
                </a>
            </div>
        </div>
    </ChartCard>
</template>
