<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { computed } from 'vue';
import { Badge } from '@/components/ui/badge';
import ChartCard from '@/components/analytics/ChartCard.vue';

interface StatementLine {
    description: string;
    quantity: number;
    unit_amount_minor: number;
    amount_minor: number;
}

interface StatementInvoice {
    id: number;
    number: string;
    status: string;
    period_start: string;
    period_end: string;
    currency: string;
    subtotal_minor: number;
    tax_minor: number;
    total_minor: number;
    lines: StatementLine[];
}

interface StatementBranch {
    id: number | null;
    name: string;
    code: string | null;
    plan_name: string | null;
    subtotal_minor: number;
    tax_minor: number;
    total_minor: number;
    invoices: StatementInvoice[];
}

interface StatementTotals {
    subtotal_minor: number;
    tax_minor: number;
    total_minor: number;
    outstanding_minor: number;
    paid_minor: number;
    invoice_count: number;
}

const props = defineProps<{
    tenant: { id: number; name: string; billing_email: string | null };
    period: { key: string; from: string; to: string; label: string };
    branches: StatementBranch[];
    totals: StatementTotals;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Hotels', href: '/platform/tenants' },
            { title: 'Statement', href: '#' },
        ],
    },
});

function formatMinor(amountMinor: number, currency: string): string {
    return `${currency} ${(amountMinor / 100).toLocaleString(undefined, {
        minimumFractionDigits: 2,
    })}`;
}

const totalCurrency = computed(
    () =>
        props.branches
            .flatMap((branch) => branch.invoices)
            .find((invoice) => invoice.currency)?.currency ?? 'NGN',
);

function branchCurrency(branch: StatementBranch): string {
    return branch.invoices[0]?.currency ?? 'NGN';
}

function onPeriodChange(event: Event): void {
    const value = (event.target as HTMLInputElement).value;

    if (!value) {
        return;
    }

    router.get(
        `/platform/tenants/${props.tenant.id}/statement`,
        { period: value },
        { preserveScroll: true },
    );
}
</script>

<template>
    <Head :title="`${tenant.name} statement`" />

    <div class="flex h-full flex-1 flex-col gap-6 p-4 md:p-6">
        <header
            class="border-border/60 flex flex-col justify-between gap-4 border-b pb-4 sm:flex-row sm:items-center"
        >
            <div>
                <Link
                    :href="`/platform/tenants/${tenant.id}`"
                    class="text-muted-foreground text-xs font-medium hover:underline"
                >
                    ← Back to {{ tenant.name }}
                </Link>
                <h1
                    class="text-foreground mt-1 text-2xl font-bold tracking-tight"
                >
                    Consolidated statement
                </h1>
                <p class="text-muted-foreground mt-0.5 text-sm">
                    {{ period.label }} · every branch's invoices, rolled up
                    {{
                        tenant.billing_email ? `· ${tenant.billing_email}` : ''
                    }}
                </p>
            </div>
            <label class="flex items-center gap-2 text-sm">
                <span class="text-muted-foreground">Period</span>
                <input
                    type="month"
                    :value="period.key"
                    class="border-input bg-background text-foreground rounded-md border px-3 py-2 text-sm"
                    @change="onPeriodChange"
                />
            </label>
        </header>

        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <ChartCard title="Hotel total" subtitle="All branches, this period">
                <p class="text-foreground text-2xl font-bold tabular-nums">
                    {{ formatMinor(totals.total_minor, totalCurrency) }}
                </p>
            </ChartCard>
            <ChartCard title="Outstanding" subtitle="Issued, awaiting payment">
                <p class="text-foreground text-2xl font-bold tabular-nums">
                    {{ formatMinor(totals.outstanding_minor, totalCurrency) }}
                </p>
            </ChartCard>
            <ChartCard title="Paid" subtitle="Settled invoices">
                <p class="text-foreground text-2xl font-bold tabular-nums">
                    {{ formatMinor(totals.paid_minor, totalCurrency) }}
                </p>
            </ChartCard>
            <ChartCard title="Invoices" subtitle="Issued in this period">
                <p class="text-foreground text-2xl font-bold tabular-nums">
                    {{ totals.invoice_count }}
                </p>
                <p class="text-muted-foreground mt-1 text-xs tabular-nums">
                    Subtotal
                    {{ formatMinor(totals.subtotal_minor, totalCurrency) }} ·
                    Tax {{ formatMinor(totals.tax_minor, totalCurrency) }}
                </p>
            </ChartCard>
        </div>

        <section
            v-for="branch in branches"
            :key="branch.id ?? 'legacy'"
            class="space-y-4"
        >
            <ChartCard
                :title="branch.name"
                :subtitle="`${branch.code ?? ''}${branch.plan_name ? ` · ${branch.plan_name}` : ''}`"
            >
                <template #header-action>
                    <span
                        class="text-foreground text-sm font-semibold tabular-nums"
                    >
                        {{
                            formatMinor(
                                branch.total_minor,
                                branchCurrency(branch),
                            )
                        }}
                    </span>
                </template>

                <div
                    v-if="branch.invoices.length === 0"
                    class="text-muted-foreground py-2 text-sm"
                >
                    No invoices for {{ period.label }}.
                </div>

                <div v-else class="space-y-5">
                    <div v-for="invoice in branch.invoices" :key="invoice.id">
                        <div class="flex flex-wrap items-center gap-2 text-sm">
                            <span class="font-medium tabular-nums">{{
                                invoice.number
                            }}</span>
                            <Badge variant="outline">{{
                                invoice.status
                            }}</Badge>
                            <span
                                class="text-muted-foreground text-xs tabular-nums"
                            >
                                {{ invoice.period_start }} →
                                {{ invoice.period_end }}
                            </span>
                            <span class="ml-auto font-medium tabular-nums">
                                {{
                                    formatMinor(
                                        invoice.total_minor,
                                        invoice.currency,
                                    )
                                }}
                            </span>
                        </div>
                        <ul
                            v-if="invoice.lines.length > 0"
                            class="text-muted-foreground mt-1.5 space-y-0.5 text-sm"
                        >
                            <li
                                v-for="(line, index) in invoice.lines"
                                :key="index"
                                class="flex items-baseline justify-between gap-3 tabular-nums"
                            >
                                <span>
                                    {{ line.description }}
                                    <span class="text-xs"
                                        >× {{ line.quantity }}</span
                                    >
                                </span>
                                <span>{{
                                    formatMinor(
                                        line.amount_minor,
                                        invoice.currency,
                                    )
                                }}</span>
                            </li>
                        </ul>
                    </div>
                </div>
            </ChartCard>
        </section>

        <p class="text-muted-foreground text-xs">
            Read-only roll-up. Each branch keeps its own invoices; this
            statement only aggregates them for the hotel.
        </p>
    </div>
</template>
