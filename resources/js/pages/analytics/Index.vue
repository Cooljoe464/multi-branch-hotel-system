<script setup lang="ts">
import { computed, defineAsyncComponent, ref } from 'vue';
import { Head, router, usePage } from '@inertiajs/vue3';
import { Button } from '@/components/ui/button';
import DatePicker from '@/components/ui/date-picker/DatePicker.vue';
import { Label } from '@/components/ui/label';
import { Card, CardContent } from '@/components/ui/card';
import { Banknote, Building2, Receipt } from '@lucide/vue';
import { formatCurrency } from '@/lib/format';
import KpiCard from '@/components/analytics/KpiCard.vue';

// Chart bundles are lazy-loaded so the page shell renders immediately.
const RevenueChart = defineAsyncComponent(
    () => import('@/components/analytics/RevenueChart.vue'),
);
const OccupancyChart = defineAsyncComponent(
    () => import('@/components/analytics/OccupancyChart.vue'),
);
const RoomTypeBreakdown = defineAsyncComponent(
    () => import('@/components/analytics/RoomTypeBreakdown.vue'),
);

const page = usePage();
const currencySymbol = computed(
    () => page.props.branch?.current?.currency_symbol || '₦',
);

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: '/dashboard' },
            { title: 'Analytics', href: '/analytics' },
        ],
    },
});

const props = defineProps<{
    kpi: {
        date: string;
        occupancy_pct: number;
        adr: number;
        revpar: number;
        revenue_7d: {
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
        revenue_30d: {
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
        room_type_performance: Array<{
            room_type_name: string;
            total_revenue: number;
            rooms_sold: number;
            adr: number;
        }>;
    };
    revenue: {
        period_days: number;
        total_room_revenue: number;
        total_tax: number;
        total_other_charges: number;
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
    occupancyTrend: Array<{
        date: string;
        occupancy_pct: number;
        occupied_rooms: number;
        total_rooms: number;
    }>;
    roomTypePerformance: Array<{
        room_type_name: string;
        total_revenue: number;
        rooms_sold: number;
        adr: number;
    }>;
    days: number;
    startDate: string | null;
    endDate: string | null;
    branch: {
        name: string;
        currency_symbol: string;
    };
}>();

const occupancySparkline = computed(() =>
    props.occupancyTrend.slice(-7).map((d) => d.occupancy_pct),
);

const netRevenueSparkline = computed(() =>
    props.revenue.daily.slice(-7).map((d) => d.net_revenue),
);

const roomRevenueSparkline = computed(() =>
    props.revenue.daily.slice(-7).map((d) => d.room_revenue),
);

const periodOptions = [
    { label: '7 Days', value: 7 },
    { label: '30 Days', value: 30 },
    { label: '90 Days', value: 90 },
];

const dateFrom = ref(props.startDate ?? '');
const dateTo = ref(props.endDate ?? '');

function changePeriod(days: number) {
    dateFrom.value = '';
    dateTo.value = '';
    router.get('/analytics', { days }, { preserveState: true });
}

function applyDateRange() {
    if (dateFrom.value && dateTo.value) {
        router.get(
            '/analytics',
            { start_date: dateFrom.value, end_date: dateTo.value },
            { preserveState: true },
        );
    }
}

function clearDateRange() {
    dateFrom.value = '';
    dateTo.value = '';
    router.get('/analytics', { days: 30 }, { preserveState: true });
}
</script>

<template>
    <Head title="Analytics" />

    <div
        class="flex h-full flex-1 flex-col gap-6 overflow-x-auto rounded-xl p-4 md:p-6"
    >
        <div
            class="border-border/60 flex flex-col justify-between gap-4 border-b pb-4 sm:flex-row sm:items-center"
        >
            <div>
                <h1 class="text-foreground text-2xl font-bold tracking-tight">
                    Analytics &amp; Reporting
                </h1>
                <p class="text-muted-foreground mt-0.5 text-sm">
                    Performance intelligence for
                    <span class="text-foreground font-medium">{{
                        branch.name
                    }}</span>
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-3">
                <div class="flex gap-2">
                    <Button
                        v-for="option in periodOptions"
                        :key="option.value"
                        size="sm"
                        :variant="
                            days === option.value && !dateFrom && !dateTo
                                ? 'default'
                                : 'outline'
                        "
                        @click="changePeriod(option.value)"
                    >
                        {{ option.label }}
                    </Button>
                </div>
                <div class="flex items-end gap-2">
                    <div class="grid gap-1.5">
                        <Label class="text-muted-foreground text-xs"
                            >From</Label
                        >
                        <DatePicker
                            v-model="dateFrom"
                            placeholder="Start date"
                            class="w-36"
                            @change="applyDateRange"
                        />
                    </div>
                    <div class="grid gap-1.5">
                        <Label class="text-muted-foreground text-xs">To</Label>
                        <DatePicker
                            v-model="dateTo"
                            :min-date="dateFrom || undefined"
                            placeholder="End date"
                            class="w-36"
                            @change="applyDateRange"
                        />
                    </div>
                    <Button
                        v-if="dateFrom || dateTo"
                        variant="ghost"
                        size="sm"
                        @click="clearDateRange"
                        class="mb-0.5"
                    >
                        Clear
                    </Button>
                </div>
            </div>
        </div>

        <!-- Top: Core KPIs -->
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <KpiCard
                title="Occupancy"
                :value="kpi.occupancy_pct"
                format="percent"
                icon="🏨"
                :sparkline="occupancySparkline"
                class="delay-75"
            />
            <KpiCard
                title="Average Daily Rate"
                :value="kpi.adr"
                format="currency"
                icon="💰"
                :sparkline="roomRevenueSparkline"
                class="delay-100"
            />
            <KpiCard
                title="RevPAR"
                :value="kpi.revpar"
                format="currency"
                icon="📈"
                :sparkline="occupancySparkline"
                class="delay-150"
            />
            <KpiCard
                :title="`Net Revenue (${days}d)`"
                :value="revenue.net_revenue"
                format="currency"
                icon="📊"
                :sparkline="netRevenueSparkline"
                class="delay-200"
            />
        </div>

        <!-- Middle: Revenue Trend + Occupancy Trend -->
        <div class="grid gap-6 lg:grid-cols-2">
            <RevenueChart
                :data="revenue.daily"
                :height="350"
                :currency-symbol="currencySymbol"
                class="delay-200"
            />
            <OccupancyChart
                :data="occupancyTrend"
                :height="350"
                class="delay-200"
            />
        </div>

        <!-- Bottom: Full-width Room Type Performance -->
        <RoomTypeBreakdown
            v-if="roomTypePerformance.length > 0"
            :data="roomTypePerformance"
            :height="350"
            :currency-symbol="currencySymbol"
            class="delay-300"
        />

        <!-- Financial Summary Mini-Cards -->
        <div class="grid gap-4 sm:grid-cols-3">
            <Card
                class="border-border/60 bg-card/95 animate-in fade-in slide-in-from-bottom-2 shadow-xs backdrop-blur-md transition-all duration-200 fill-mode-both delay-300 hover:shadow-md"
            >
                <CardContent class="flex items-center justify-between p-5">
                    <div>
                        <p class="text-muted-foreground text-xs font-medium">
                            Total Room Revenue
                        </p>
                        <p
                            class="mt-1.5 text-2xl font-bold tracking-tight text-indigo-600 tabular-nums dark:text-indigo-400"
                        >
                            {{
                                formatCurrency(
                                    revenue.total_room_revenue,
                                    currencySymbol,
                                )
                            }}
                        </p>
                    </div>
                    <div
                        class="flex h-10 w-10 items-center justify-center rounded-lg border border-indigo-500/20 bg-indigo-500/10 text-indigo-600 dark:text-indigo-400"
                    >
                        <Building2 class="h-5 w-5" />
                    </div>
                </CardContent>
            </Card>

            <Card
                class="border-border/60 bg-card/95 animate-in fade-in slide-in-from-bottom-2 shadow-xs backdrop-blur-md transition-all duration-200 fill-mode-both delay-300 hover:shadow-md"
            >
                <CardContent class="flex items-center justify-between p-5">
                    <div>
                        <p class="text-muted-foreground text-xs font-medium">
                            Total Tax
                        </p>
                        <p
                            class="mt-1.5 text-2xl font-bold tracking-tight text-amber-600 tabular-nums dark:text-amber-400"
                        >
                            {{
                                formatCurrency(
                                    revenue.total_tax,
                                    currencySymbol,
                                )
                            }}
                        </p>
                    </div>
                    <div
                        class="flex h-10 w-10 items-center justify-center rounded-lg border border-amber-500/20 bg-amber-500/10 text-amber-600 dark:text-amber-400"
                    >
                        <Receipt class="h-5 w-5" />
                    </div>
                </CardContent>
            </Card>

            <Card
                class="border-border/60 bg-card/95 animate-in fade-in slide-in-from-bottom-2 shadow-xs backdrop-blur-md transition-all duration-200 fill-mode-both delay-300 hover:shadow-md"
            >
                <CardContent class="flex items-center justify-between p-5">
                    <div>
                        <p class="text-muted-foreground text-xs font-medium">
                            Total Payments
                        </p>
                        <p
                            class="mt-1.5 text-2xl font-bold tracking-tight text-emerald-600 tabular-nums dark:text-emerald-400"
                        >
                            {{
                                formatCurrency(
                                    revenue.total_payments,
                                    currencySymbol,
                                )
                            }}
                        </p>
                    </div>
                    <div
                        class="flex h-10 w-10 items-center justify-center rounded-lg border border-emerald-500/20 bg-emerald-500/10 text-emerald-600 dark:text-emerald-400"
                    >
                        <Banknote class="h-5 w-5" />
                    </div>
                </CardContent>
            </Card>
        </div>
    </div>
</template>
