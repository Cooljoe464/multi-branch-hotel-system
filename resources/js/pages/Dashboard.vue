<script setup lang="ts">
import { computed, defineAsyncComponent, ref } from 'vue';
import { Head, router, usePage } from '@inertiajs/vue3';
import { Button } from '@/components/ui/button';
import DatePicker from '@/components/ui/date-picker/DatePicker.vue';
import { dashboard } from '@/routes';
import KpiCard from '@/components/analytics/KpiCard.vue';
import { formatDate } from '@/lib/dates';

// Chart bundles are lazy-loaded so the dashboard shell paints instantly.
const RevenueChart = defineAsyncComponent(
    () => import('@/components/analytics/RevenueChart.vue'),
);
const OccupancyChart = defineAsyncComponent(
    () => import('@/components/analytics/OccupancyChart.vue'),
);
const RoomTypeBreakdown = defineAsyncComponent(
    () => import('@/components/analytics/RoomTypeBreakdown.vue'),
);
const RoomStatusDonut = defineAsyncComponent(
    () => import('@/components/analytics/RoomStatusDonut.vue'),
);
const OccupancyGauge = defineAsyncComponent(
    () => import('@/components/analytics/OccupancyGauge.vue'),
);

const page = usePage();
const currencySymbol = computed(
    () =>
        (page.props.branchContext ?? page.props.branch)?.current
            ?.currency_symbol || '₦',
);

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Dashboard',
                href: dashboard(),
            },
        ],
    },
});

const props = defineProps<{
    kpi: {
        date: string;
        occupancy_pct: number;
        adr?: number;
        revpar?: number;
        revenue_7d?: {
            total_room_revenue: number;
            total_tax: number;
            total_payments: number;
            net_revenue: number;
            daily: Array<{
                date: string;
                room_revenue: number;
                tax: number;
                other_charges: number;
                payments: number;
                net_revenue: number;
            }>;
        };
        revenue_30d?: {
            total_room_revenue: number;
            total_tax: number;
            total_payments: number;
            net_revenue: number;
            daily: Array<{
                date: string;
                room_revenue: number;
                tax: number;
                other_charges: number;
                payments: number;
                net_revenue: number;
            }>;
        };
        occupancy_trend_30d: Array<{
            date: string;
            occupancy_pct: number;
            occupied_rooms: number;
            total_rooms: number;
        }>;
        room_type_performance?: Array<{
            room_type_name: string;
            total_revenue: number;
            rooms_sold: number;
            adr: number;
        }>;
    };
    branch: {
        name: string;
        currency_symbol: string;
    };
    days: number;
    startDate: string | null;
    endDate: string | null;
    can: {
        financials: boolean;
        rooms: boolean;
    };
    roomStatusCounts?: {
        available: number;
        occupied: number;
        dirty: number;
        out_of_order: number;
    };
}>();

const netRevenue30d = computed(() => props.kpi.revenue_30d?.net_revenue ?? 0);
const revenueDaily = computed(() => props.kpi.revenue_30d?.daily ?? []);
const roomTypePerformance = computed(
    () => props.kpi.room_type_performance ?? [],
);
const roomStatusCounts = computed(
    () =>
        props.roomStatusCounts ?? {
            available: 0,
            occupied: 0,
            dirty: 0,
            out_of_order: 0,
        },
);

const showRoomTypeBreakdown = computed(
    () => props.can.financials && roomTypePerformance.value.length > 0,
);

const occupancySparkline = computed(() =>
    props.kpi.occupancy_trend_30d.slice(-7).map((d) => d.occupancy_pct),
);

const netRevenueSparkline = computed(() => {
    const source = props.kpi.revenue_7d?.daily ?? revenueDaily.value;
    return source.slice(-7).map((d) => d.net_revenue);
});

const roomRevenueSparkline = computed(() => {
    const source = props.kpi.revenue_7d?.daily ?? revenueDaily.value;
    return source.slice(-7).map((d) => d.room_revenue);
});

const latestOccupancyPoint = computed(
    () =>
        props.kpi.occupancy_trend_30d[
            props.kpi.occupancy_trend_30d.length - 1
        ],
);

function computeHalfDelta(values: number[]):
    | {
          value: number;
          direction: 'up' | 'down' | 'neutral';
      }
    | undefined {
    if (values.length < 4) {
        return undefined;
    }
    const mid = Math.floor(values.length / 2);
    const prev = values.slice(0, mid).reduce((sum, v) => sum + v, 0);
    const curr = values.slice(mid).reduce((sum, v) => sum + v, 0);
    if (prev === 0) {
        return undefined;
    }
    const pct = ((curr - prev) / Math.abs(prev)) * 100;
    const direction = pct > 0.5 ? 'up' : pct < -0.5 ? 'down' : 'neutral';
    return { value: Number(pct.toFixed(1)), direction };
}

const occupancyTrendDelta = computed(() =>
    computeHalfDelta(props.kpi.occupancy_trend_30d.map((d) => d.occupancy_pct)),
);

const revenueTrendDelta = computed(() =>
    computeHalfDelta(revenueDaily.value.map((d) => d.net_revenue)),
);

const periodOptions = [
    { label: '7D', value: 7 },
    { label: '30D', value: 30 },
    { label: '90D', value: 90 },
];

const dateFrom = ref(props.startDate ?? '');
const dateTo = ref(props.endDate ?? '');

function changePeriod(days: number) {
    dateFrom.value = '';
    dateTo.value = '';
    router.get('/dashboard', { days }, { preserveState: true });
}

function applyDateRange() {
    if (dateFrom.value && dateTo.value) {
        router.get(
            '/dashboard',
            { start_date: dateFrom.value, end_date: dateTo.value },
            { preserveState: true },
        );
    }
}

function clearDateRange() {
    dateFrom.value = '';
    dateTo.value = '';
    router.get('/dashboard', { days: 30 }, { preserveState: true });
}
</script>

<template>
    <Head title="Dashboard" />

    <div class="flex h-full flex-1 flex-col gap-6 p-4 md:p-6">
        <!-- Header & Controls -->
        <div
            class="border-border/60 flex flex-col justify-between gap-4 border-b pb-4 lg:flex-row lg:items-center"
        >
            <div class="space-y-1">
                <div class="flex flex-wrap items-center gap-3">
                    <h1
                        class="text-foreground text-2xl font-bold tracking-tight"
                    >
                        Dashboard
                    </h1>
                    <div
                        class="bg-muted/70 text-muted-foreground border-border/60 inline-flex items-center gap-1.5 rounded-full border px-2.5 py-0.5 text-xs font-medium"
                    >
                        <span
                            class="size-1.5 animate-pulse rounded-full bg-emerald-500"
                        ></span>
                        <span class="tabular-nums"
                            >As of {{ formatDate(kpi.date) }}</span
                        >
                    </div>
                </div>
                <p class="text-muted-foreground text-sm">
                    Operations cockpit for
                    <span class="text-foreground font-medium">{{
                        branch.name
                    }}</span>
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-2.5">
                <div
                    class="border-border/60 bg-muted/50 inline-flex items-center rounded-lg border p-0.5"
                >
                    <Button
                        v-for="option in periodOptions"
                        :key="option.value"
                        size="sm"
                        :variant="
                            days === option.value && !dateFrom && !dateTo
                                ? 'default'
                                : 'ghost'
                        "
                        class="h-7 px-3 text-xs font-medium"
                        @click="changePeriod(option.value)"
                    >
                        {{ option.label }}
                    </Button>
                </div>

                <div class="flex items-center gap-2">
                    <DatePicker
                        v-model="dateFrom"
                        placeholder="From date"
                        class="w-36"
                        @change="applyDateRange"
                    />
                    <span class="text-muted-foreground text-xs">–</span>
                    <DatePicker
                        v-model="dateTo"
                        :min-date="dateFrom || undefined"
                        placeholder="To date"
                        class="w-36"
                        @change="applyDateRange"
                    />
                    <Button
                        v-if="dateFrom || dateTo"
                        variant="ghost"
                        size="sm"
                        class="h-8 px-2.5 text-xs"
                        @click="clearDateRange"
                    >
                        Clear
                    </Button>
                </div>
            </div>
        </div>

        <!-- Band 1: Core KPI Strip -->
        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <KpiCard
                title="Occupancy"
                :value="kpi.occupancy_pct"
                format="percent"
                icon="🏨"
                subtitle="Current property fill"
                :sparkline="occupancySparkline"
                :trend="occupancyTrendDelta"
                class="delay-75"
            />
            <KpiCard
                v-if="can.financials"
                title="Average Daily Rate"
                :value="kpi.adr ?? 0"
                format="currency"
                icon="💰"
                subtitle="Per occupied room"
                :sparkline="roomRevenueSparkline"
                class="delay-100"
            />
            <KpiCard
                v-if="can.financials"
                title="RevPAR"
                :value="kpi.revpar ?? 0"
                format="currency"
                icon="📈"
                subtitle="Revenue per available room"
                :sparkline="occupancySparkline"
                class="delay-150"
            />
            <KpiCard
                v-if="can.financials"
                :title="`Net Revenue (${days}d)`"
                :value="netRevenue30d"
                format="currency"
                icon="📊"
                subtitle="Selected period total"
                :sparkline="netRevenueSparkline"
                :trend="revenueTrendDelta"
                class="delay-200"
            />
        </div>

        <!-- Band 2: Revenue / Occupancy Trend + Occupancy Gauge -->
        <div class="grid items-stretch gap-6 lg:grid-cols-12">
            <div v-if="can.financials" class="lg:col-span-8">
                <RevenueChart
                    :data="revenueDaily"
                    :height="310"
                    :currency-symbol="currencySymbol"
                    class="h-full delay-200"
                />
            </div>
            <div v-else class="lg:col-span-8">
                <OccupancyChart
                    :data="kpi.occupancy_trend_30d"
                    :height="310"
                    class="h-full delay-200"
                />
            </div>

            <div class="lg:col-span-4">
                <OccupancyGauge
                    :occupancy-pct="kpi.occupancy_pct"
                    :target-pct="70"
                    :occupied-rooms="latestOccupancyPoint?.occupied_rooms"
                    :total-rooms="latestOccupancyPoint?.total_rooms"
                    :height="230"
                    class="h-full delay-300"
                />
            </div>
        </div>

        <!-- Band 3: Room Type Performance + Room Status Donut -->
        <div
            v-if="showRoomTypeBreakdown || can.rooms"
            class="grid items-stretch gap-6 lg:grid-cols-12"
        >
            <div
                v-if="showRoomTypeBreakdown"
                :class="can.rooms ? 'lg:col-span-8' : 'lg:col-span-12'"
            >
                <RoomTypeBreakdown
                    :data="roomTypePerformance"
                    :currency-symbol="currencySymbol"
                    :height="320"
                    class="h-full delay-300"
                />
            </div>

            <div
                v-if="can.rooms"
                :class="
                    showRoomTypeBreakdown ? 'lg:col-span-4' : 'lg:col-span-12'
                "
            >
                <RoomStatusDonut
                    :counts="roomStatusCounts"
                    :height="205"
                    class="h-full delay-300"
                />
            </div>
        </div>
    </div>
</template>
