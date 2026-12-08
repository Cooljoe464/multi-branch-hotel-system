<script setup lang="ts">
import { ref, computed } from 'vue';
import { Head, router, usePage } from '@inertiajs/vue3';
import { Button } from '@/components/ui/button';
import DatePicker from '@/components/ui/date-picker/DatePicker.vue';
import { Label } from '@/components/ui/label';
import KpiCard from '@/components/analytics/KpiCard.vue';
import { formatCurrency } from '@/lib/format';

const page = usePage();
const currencySymbol = computed(
    () => page.props.branch?.current?.currency_symbol || '₦',
);

const props = defineProps<{
    summary: {
        scope: string;
        tenant_id: number | null;
        date: string;
        days: number;
        branches: Array<{
            branch_id: number;
            branch_name: string;
            occupancy_pct: number;
            adr: number;
            revpar: number;
            total_room_revenue: number;
        }>;
        totals: {
            branches: number;
            rooms_sold: number;
            total_rooms: number;
            occupancy_pct: number;
            total_room_revenue: number;
            adr: number;
            revpar: number;
        };
    };
    days: number;
    startDate: string | null;
    endDate: string | null;
    tenantId: number | null;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: '/dashboard' },
            { title: 'Analytics', href: '/analytics' },
            { title: 'Portfolio Analytics', href: '/analytics/portfolio' },
        ],
    },
});

const periodOptions = [
    { label: '7 Days', value: 7 },
    { label: '30 Days', value: 30 },
    { label: '90 Days', value: 90 },
];

const dateFrom = ref(props.startDate ?? '');
const dateTo = ref(props.endDate ?? '');

const scopeLabel = computed(() =>
    props.summary.scope === 'portfolio' ? 'Portfolio' : 'Tenant',
);

function changePeriod(days: number) {
    dateFrom.value = '';
    dateTo.value = '';
    router.get('/analytics/portfolio', { days }, { preserveState: true });
}

function applyDateRange() {
    if (dateFrom.value && dateTo.value) {
        router.get(
            '/analytics/portfolio',
            { start_date: dateFrom.value, end_date: dateTo.value },
            { preserveState: true },
        );
    }
}

function clearDateRange() {
    dateFrom.value = '';
    dateTo.value = '';
    router.get('/analytics/portfolio', { days: 30 }, { preserveState: true });
}
</script>

<template>
    <Head title="Portfolio Analytics" />

    <div
        class="flex h-full flex-1 flex-col gap-6 overflow-x-auto rounded-xl p-4"
    >
        <div class="flex items-center justify-between">
            <div>
                <h1 class="text-foreground text-2xl font-bold">
                    Portfolio Analytics
                </h1>
                <p class="text-muted-foreground text-sm">
                    Blended performance across
                    {{ props.summary.totals.branches }}
                    {{
                        props.summary.totals.branches === 1
                            ? 'branch'
                            : 'branches'
                    }}
                </p>
            </div>
            <div class="flex items-center gap-3">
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

        <div class="grid gap-4 md:grid-cols-4">
            <KpiCard
                title="Occupancy"
                :value="summary.totals.occupancy_pct"
                format="percent"
                icon="🏨"
            />
            <KpiCard
                title="Average Daily Rate"
                :value="summary.totals.adr"
                format="currency"
                icon="💰"
            />
            <KpiCard
                title="RevPAR"
                :value="summary.totals.revpar"
                format="currency"
                icon="📈"
            />
            <KpiCard
                title="Total Room Revenue"
                :value="summary.totals.total_room_revenue"
                format="currency"
                icon="📊"
            />
        </div>

        <div class="rounded-xl border p-6 shadow-sm">
            <div class="flex items-center justify-between">
                <h3 class="text-lg font-semibold">Branch Breakdown</h3>
                <span class="text-muted-foreground text-sm">
                    Scope: {{ scopeLabel }} · {{ summary.date }}
                </span>
            </div>

            <div v-if="summary.branches.length === 0" class="py-8 text-center">
                <p class="text-muted-foreground text-sm">
                    No branch data is available for this portfolio yet.
                </p>
            </div>

            <table v-else class="w-full caption-bottom text-sm">
                <thead>
                    <tr class="border-b">
                        <th
                            class="text-muted-foreground h-12 px-4 text-left font-medium"
                        >
                            Branch
                        </th>
                        <th
                            class="text-muted-foreground h-12 px-4 text-right font-medium"
                        >
                            Occupancy
                        </th>
                        <th
                            class="text-muted-foreground h-12 px-4 text-right font-medium"
                        >
                            ADR
                        </th>
                        <th
                            class="text-muted-foreground h-12 px-4 text-right font-medium"
                        >
                            RevPAR
                        </th>
                        <th
                            class="text-muted-foreground h-12 px-4 text-right font-medium"
                        >
                            Room Revenue
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="branch in summary.branches"
                        :key="branch.branch_id"
                        class="border-b last:border-b-0"
                    >
                        <td class="px-4 py-3 font-medium">
                            {{ branch.branch_name }}
                        </td>
                        <td class="px-4 py-3 text-right">
                            {{ branch.occupancy_pct }}%
                        </td>
                        <td class="px-4 py-3 text-right">
                            {{ formatCurrency(branch.adr, currencySymbol, 0) }}
                        </td>
                        <td class="px-4 py-3 text-right">
                            {{
                                formatCurrency(branch.revpar, currencySymbol, 0)
                            }}
                        </td>
                        <td class="px-4 py-3 text-right">
                            {{
                                formatCurrency(
                                    branch.total_room_revenue,
                                    currencySymbol,
                                    0,
                                )
                            }}
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</template>
