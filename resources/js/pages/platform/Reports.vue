<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { Download } from '@lucide/vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import ChartCard from '@/components/analytics/ChartCard.vue';

interface Summary {
    generated_at: string;
    tenants_by_status: Record<string, number>;
    subscriptions_by_status: Record<string, number>;
    plan_mix: { plan: string; active: number }[];
    mrr: { currency: string; amount_minor: number }[];
    receivables: {
        count: number;
        overdue_count: number;
        total_minor: number;
        overdue_minor: number;
    };
    usage_30_days: { metric: string; total: number }[];
    pending_approvals: number;
    active_support_sessions: number;
}

defineProps<{ summary: Summary }>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: '/dashboard' },
            { title: 'Platform Reports', href: '#' },
        ],
    },
});

function formatMinor(amountMinor: number, currency: string): string {
    return `${currency} ${(amountMinor / 100).toLocaleString(undefined, {
        minimumFractionDigits: 2,
    })}`;
}

function exportCsv(): void {
    window.location.href = '/platform/reports/export';
}
</script>

<template>
    <Head title="Platform Reports" />

    <div class="flex h-full flex-1 flex-col gap-6 p-4 md:p-6">
        <header
            class="border-border/60 flex flex-col justify-between gap-4 border-b pb-4 sm:flex-row sm:items-center"
        >
            <div>
                <h1 class="text-foreground text-2xl font-bold tracking-tight">
                    Platform Reports
                </h1>
                <p class="text-muted-foreground mt-0.5 text-sm">
                    Recurring revenue, plan mix, receivables and metered usage
                    across the platform. Aggregates only — no guest data.
                </p>
                <p class="text-muted-foreground mt-1 text-xs tabular-nums">
                    Generated {{ summary.generated_at }}
                </p>
            </div>
            <Button
                size="sm"
                variant="outline"
                class="w-full shrink-0 sm:w-auto"
                @click="exportCsv"
            >
                <Download class="mr-1.5 h-3.5 w-3.5" />
                Export CSV
            </Button>
        </header>

        <section class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <div
                v-for="row in summary.mrr"
                :key="row.currency"
                class="border-border/60 bg-card/95 animate-in fade-in slide-in-from-bottom-2 rounded-xl border p-5 shadow-xs backdrop-blur-md fill-mode-both delay-75"
            >
                <p
                    class="text-muted-foreground text-xs font-medium tracking-wide uppercase"
                >
                    MRR · {{ row.currency }}
                </p>
                <p
                    class="text-foreground mt-2 text-2xl font-bold tracking-tight tabular-nums"
                >
                    {{ formatMinor(row.amount_minor, row.currency) }}
                </p>
            </div>

            <div
                class="border-border/60 bg-card/95 animate-in fade-in slide-in-from-bottom-2 rounded-xl border p-5 shadow-xs backdrop-blur-md fill-mode-both delay-100"
            >
                <p
                    class="text-muted-foreground text-xs font-medium tracking-wide uppercase"
                >
                    Open invoices
                </p>
                <p
                    class="text-foreground mt-2 text-2xl font-bold tracking-tight tabular-nums"
                >
                    {{ summary.receivables.count }}
                </p>
                <p class="text-muted-foreground mt-1 text-xs tabular-nums">
                    {{ summary.receivables.overdue_count }} overdue
                </p>
            </div>

            <div
                class="border-border/60 bg-card/95 animate-in fade-in slide-in-from-bottom-2 rounded-xl border p-5 shadow-xs backdrop-blur-md fill-mode-both delay-150"
            >
                <p
                    class="text-muted-foreground text-xs font-medium tracking-wide uppercase"
                >
                    Pending approvals
                </p>
                <p
                    class="text-foreground mt-2 text-2xl font-bold tracking-tight tabular-nums"
                >
                    {{ summary.pending_approvals }}
                </p>
            </div>

            <div
                class="border-border/60 bg-card/95 animate-in fade-in slide-in-from-bottom-2 rounded-xl border p-5 shadow-xs backdrop-blur-md fill-mode-both delay-200"
            >
                <p
                    class="text-muted-foreground text-xs font-medium tracking-wide uppercase"
                >
                    Active support sessions
                </p>
                <p
                    class="text-foreground mt-2 text-2xl font-bold tracking-tight tabular-nums"
                >
                    {{ summary.active_support_sessions }}
                </p>
            </div>
        </section>

        <ChartCard
            title="Receivables"
            subtitle="Total outstanding and overdue subscription balances"
            class="delay-200"
        >
            <div class="grid gap-4 pt-1 sm:grid-cols-2">
                <div
                    class="border-border/50 bg-muted/30 rounded-xl border p-4"
                >
                    <p
                        class="text-muted-foreground text-xs font-medium uppercase"
                    >
                        Outstanding
                    </p>
                    <p
                        class="text-foreground mt-1 text-xl font-bold tabular-nums"
                    >
                        {{
                            formatMinor(summary.receivables.total_minor, 'NGN')
                        }}
                    </p>
                </div>
                <div
                    class="border-border/50 bg-muted/30 rounded-xl border p-4"
                >
                    <p
                        class="text-muted-foreground text-xs font-medium uppercase"
                    >
                        Overdue
                    </p>
                    <p
                        class="mt-1 text-xl font-bold text-rose-600 tabular-nums dark:text-rose-400"
                    >
                        {{
                            formatMinor(
                                summary.receivables.overdue_minor,
                                'NGN',
                            )
                        }}
                    </p>
                </div>
            </div>
        </ChartCard>

        <div class="grid gap-6 lg:grid-cols-2">
            <ChartCard title="Tenants by status" class="delay-200">
                <ul class="divide-border/60 divide-y text-sm">
                    <li
                        v-for="(count, status) in summary.tenants_by_status"
                        :key="status"
                        class="flex items-center justify-between py-2.5"
                    >
                        <Badge variant="outline">{{ status }}</Badge>
                        <span class="font-semibold tabular-nums">{{
                            count
                        }}</span>
                    </li>
                </ul>
            </ChartCard>

            <ChartCard title="Subscriptions by status" class="delay-200">
                <ul class="divide-border/60 divide-y text-sm">
                    <li
                        v-for="(
                            count, status
                        ) in summary.subscriptions_by_status"
                        :key="status"
                        class="flex items-center justify-between py-2.5"
                    >
                        <Badge variant="outline">{{ status }}</Badge>
                        <span class="font-semibold tabular-nums">{{
                            count
                        }}</span>
                    </li>
                </ul>
            </ChartCard>

            <ChartCard title="Plan mix" class="delay-300">
                <ul
                    v-if="summary.plan_mix.length > 0"
                    class="divide-border/60 divide-y text-sm"
                >
                    <li
                        v-for="row in summary.plan_mix"
                        :key="row.plan"
                        class="flex items-center justify-between py-2.5"
                    >
                        <span>{{ row.plan }}</span>
                        <span class="font-semibold tabular-nums">{{
                            row.active
                        }}</span>
                    </li>
                </ul>
                <p v-else class="text-muted-foreground py-4 text-sm">
                    No active subscriptions.
                </p>
            </ChartCard>

            <ChartCard title="Usage · last 30 days" class="delay-300">
                <ul
                    v-if="summary.usage_30_days.length > 0"
                    class="divide-border/60 divide-y text-sm"
                >
                    <li
                        v-for="row in summary.usage_30_days"
                        :key="row.metric"
                        class="flex items-center justify-between py-2.5"
                    >
                        <span>{{ row.metric }}</span>
                        <span class="font-semibold tabular-nums">{{
                            row.total.toLocaleString()
                        }}</span>
                    </li>
                </ul>
                <p v-else class="text-muted-foreground py-4 text-sm">
                    No metered usage recorded.
                </p>
            </ChartCard>
        </div>
    </div>
</template>
