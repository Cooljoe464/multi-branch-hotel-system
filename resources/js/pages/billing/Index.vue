<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

interface SubscriptionPayload {
    id: number;
    plan: {
        key: string | null;
        name: string | null;
        description: string | null;
    };
    billing_cycle: string;
    status: string;
    amount_minor: number;
    currency: string;
    interval: string;
    trial_ends_at: string | null;
    current_period_ends_at: string | null;
    past_due_at: string | null;
    grace_ends_at: string | null;
    restricted_at: string | null;
    scheduled_change_at: string | null;
    scheduled_plan: { id: number; key: string; name: string } | null;
}

interface AddonRow {
    id: number;
    key: string | null;
    name: string | null;
    description: string | null;
    amount_minor: number;
    currency: string;
    interval: string | null;
    effective_from: string | null;
}

interface CatalogueRow {
    id: number;
    key: string;
    name: string;
    description: string | null;
    amount_minor: number | null;
    currency: string;
    interval: string;
    active: boolean;
}

interface PlanRow {
    id: number;
    key: string;
    name: string;
    description: string | null;
    highlights: string[];
    amount_minor: number;
    currency: string;
    interval: string;
    current: boolean;
    upgrade: boolean;
}

interface InvoiceLine {
    description: string;
    quantity: number;
    amount_minor: number;
}

interface InvoiceRow {
    id: number;
    number: string;
    period_start: string;
    period_end: string;
    currency: string;
    subtotal_minor: number;
    tax_minor: number;
    total_minor: number;
    status: string;
    issued_at: string | null;
    due_at: string | null;
    paid_at: string | null;
    lines: InvoiceLine[];
    pending_intent: { provider: string; checkout_url: string | null } | null;
    pending_claim: { reference: string; amount_minor: number } | null;
}

interface LimitRow {
    key: string;
    label: string;
    limit: number | null;
    used: number;
}

interface HotelBranch {
    id: number;
    name: string;
    currency: string;
    plan: string | null;
    status: string | null;
    outstanding_minor: number;
    current: boolean;
}

const props = defineProps<{
    branch: { id: number; name: string; currency: string };
    subscription: SubscriptionPayload | null;
    addons: AddonRow[];
    catalogue: CatalogueRow[];
    plans: PlanRow[];
    invoices: InvoiceRow[];
    limits: LimitRow[];
    hotel: {
        branches: HotelBranch[];
        outstanding_minor: number;
        currency: string;
    };
    payments: {
        selfService: boolean;
        providers: string[];
        bank: {
            bank: string;
            account_name: string;
            account_number: string;
            note: string;
        };
    };
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: '/dashboard' },
            { title: 'Billing & Add-ons', href: '/billing' },
        ],
    },
});

const highlightedAddon = computed<string | null>(() => {
    if (typeof window === 'undefined') {
        return null;
    }

    return new URLSearchParams(window.location.search).get('addon');
});

function formatMinor(amountMinor: number, currency: string): string {
    return new Intl.NumberFormat(undefined, {
        style: 'currency',
        currency,
    }).format(amountMinor / 100);
}

function formatDate(value: string | null): string {
    if (!value) {
        return '—';
    }

    return new Date(value).toLocaleDateString(undefined, {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
    });
}

function statusVariant(
    status: string,
): 'default' | 'secondary' | 'destructive' | 'outline' {
    switch (status) {
        case 'active':
            return 'default';
        case 'trialing':
            return 'secondary';
        case 'past_due':
        case 'grace':
        case 'restricted':
            return 'destructive';
        default:
            return 'outline';
    }
}

function invoiceVariant(
    status: string,
): 'default' | 'secondary' | 'destructive' | 'outline' {
    switch (status) {
        case 'paid':
            return 'default';
        case 'void':
        case 'frozen':
            return 'destructive';
        default:
            return 'outline';
    }
}

const canManage = computed(() => props.payments.selfService);

/* ---------------------------------------------------------------- add-ons */

const addonToAdd = ref<CatalogueRow | null>(null);
const addonToRemove = ref<AddonRow | null>(null);

function confirmAdd(): void {
    if (!addonToAdd.value) {
        return;
    }

    router.post(
        `/billing/addons/${addonToAdd.value.id}`,
        {},
        {
            preserveScroll: true,
            onSuccess: () => {
                addonToAdd.value = null;
            },
        },
    );
}

function confirmRemove(): void {
    if (!addonToRemove.value) {
        return;
    }

    router.delete(`/billing/addons/${addonToRemove.value.id}`, {
        preserveScroll: true,
        onSuccess: () => {
            addonToRemove.value = null;
        },
    });
}

/* ------------------------------------------------------------------ plans */

const planTarget = ref<PlanRow | null>(null);
const planForm = useForm({ plan_id: 0, timing: 'immediate' });

function openPlanDialog(plan: PlanRow): void {
    planTarget.value = plan;
    planForm.plan_id = plan.id;
    planForm.timing = plan.upgrade ? 'immediate' : 'end_of_cycle';
}

function submitPlan(timing: 'immediate' | 'end_of_cycle'): void {
    if (!planTarget.value) {
        return;
    }

    planForm.plan_id = planTarget.value.id;
    planForm.timing = timing;
    planForm.post('/billing/plan', {
        preserveScroll: true,
        onSuccess: () => {
            planTarget.value = null;
        },
    });
}

function cancelScheduledChange(): void {
    router.delete('/billing/plan/scheduled', { preserveScroll: true });
}

/* --------------------------------------------------------------- payments */

const paymentInvoice = ref<InvoiceRow | null>(null);
const checkoutProvider = ref<string>('');
const claimForm = useForm({
    reference: '',
    amount_minor: 0,
    paid_on: new Date().toISOString().slice(0, 10),
    note: '',
    payment: '',
});

function openPayment(invoice: InvoiceRow): void {
    paymentInvoice.value = invoice;
    checkoutProvider.value = props.payments.providers[0] ?? '';
    claimForm.reset();
    claimForm.amount_minor = invoice.total_minor;
}

function payOnline(): void {
    if (!paymentInvoice.value || checkoutProvider.value === '') {
        return;
    }

    router.post(`/billing/invoices/${paymentInvoice.value.id}/checkout`, {
        provider: checkoutProvider.value,
    });
}

function submitClaim(): void {
    if (!paymentInvoice.value) {
        return;
    }

    claimForm.post(`/billing/invoices/${paymentInvoice.value.id}/claims`, {
        preserveScroll: true,
        onSuccess: () => {
            paymentInvoice.value = null;
            claimForm.reset();
        },
    });
}
</script>

<template>
    <Head title="Billing & Add-ons" />

    <div class="flex h-full flex-1 flex-col gap-6 p-4 md:p-6">
        <header
            class="border-border/60 flex flex-col justify-between gap-4 border-b pb-4 sm:flex-row sm:items-center"
        >
            <div>
                <h1 class="text-foreground text-2xl font-bold tracking-tight">
                    Billing &amp; Add-ons
                </h1>
                <p class="text-muted-foreground mt-0.5 text-sm">
                    {{ branch.name }} · plan, add-ons and invoices for this
                    property.
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <Badge
                    v-if="subscription"
                    :variant="statusVariant(subscription.status)"
                >
                    {{ subscription.status.replace('_', ' ') }}
                </Badge>
                <span
                    class="bg-muted/70 text-muted-foreground border-border/60 inline-flex items-center rounded-full border px-3 py-1 text-xs font-medium tabular-nums"
                >
                    {{ addons.length }} add-on(s)
                </span>
            </div>
        </header>

        <div
            v-if="highlightedAddon"
            class="border-primary/40 bg-primary/5 text-foreground rounded-lg border p-3 text-sm"
        >
            The feature you tried to open is available as an add-on. Add
            <strong>{{ highlightedAddon }}</strong> below to unlock it
            immediately.
        </div>

        <div
            v-if="!subscription"
            class="border-border/60 bg-card rounded-lg border p-6 text-center"
        >
            <p class="text-foreground font-medium">
                This property has no plan yet.
            </p>
            <p class="text-muted-foreground mt-1 text-sm">
                Contact support to activate billing for
                {{ branch.name }}.
            </p>
        </div>

        <template v-else>
            <div class="grid gap-4 lg:grid-cols-3">
                <Card>
                    <CardHeader>
                        <CardTitle>Your plan</CardTitle>
                        <CardDescription>
                            {{ subscription.plan.name }}
                            <span class="capitalize">
                                · {{ subscription.billing_cycle }}
                            </span>
                        </CardDescription>
                    </CardHeader>
                    <CardContent class="space-y-3 text-sm">
                        <div class="flex items-baseline justify-between">
                            <span class="text-muted-foreground">Price</span>
                            <span class="text-foreground text-lg font-semibold">
                                {{
                                    formatMinor(
                                        subscription.amount_minor,
                                        subscription.currency,
                                    )
                                }}
                                <span
                                    class="text-muted-foreground text-xs font-normal"
                                >
                                    /
                                    {{
                                        subscription.interval === 'annual'
                                            ? 'year'
                                            : 'month'
                                    }}
                                </span>
                            </span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-muted-foreground">
                                {{
                                    subscription.status === 'trialing'
                                        ? 'Trial ends'
                                        : 'Renews'
                                }}
                            </span>
                            <span class="text-foreground">
                                {{
                                    formatDate(
                                        subscription.status === 'trialing'
                                            ? subscription.trial_ends_at
                                            : subscription.current_period_ends_at,
                                    )
                                }}
                            </span>
                        </div>
                        <div
                            v-if="subscription.scheduled_plan"
                            class="border-border/60 bg-muted/40 rounded-md border p-2 text-xs"
                        >
                            Switching to
                            <strong>{{
                                subscription.scheduled_plan.name
                            }}</strong>
                            on
                            {{ formatDate(subscription.scheduled_change_at) }}.
                            <button
                                v-if="canManage"
                                class="text-primary ml-1 underline"
                                @click="cancelScheduledChange"
                            >
                                Cancel
                            </button>
                        </div>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle>Usage vs limits</CardTitle>
                        <CardDescription>
                            What this branch is using against its plan.
                        </CardDescription>
                    </CardHeader>
                    <CardContent class="space-y-3 text-sm">
                        <div
                            v-for="limit in limits"
                            :key="limit.key"
                            class="space-y-1"
                        >
                            <div class="flex justify-between">
                                <span class="text-muted-foreground">{{
                                    limit.label
                                }}</span>
                                <span class="text-foreground tabular-nums">
                                    {{ limit.used }} /
                                    {{ limit.limit ?? '∞' }}
                                </span>
                            </div>
                            <div
                                class="bg-muted h-1.5 overflow-hidden rounded-full"
                            >
                                <div
                                    class="bg-primary h-full"
                                    :style="{
                                        width:
                                            limit.limit && limit.limit > 0
                                                ? Math.min(
                                                      100,
                                                      (limit.used /
                                                          limit.limit) *
                                                          100,
                                                  ) + '%'
                                                : '0%',
                                    }"
                                />
                            </div>
                        </div>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle>Active add-ons</CardTitle>
                        <CardDescription>
                            Features bought for this property.
                        </CardDescription>
                    </CardHeader>
                    <CardContent class="space-y-2 text-sm">
                        <p
                            v-if="addons.length === 0"
                            class="text-muted-foreground py-2 text-sm"
                        >
                            No add-ons active.
                        </p>
                        <div
                            v-for="addon in addons"
                            :key="addon.id"
                            class="border-border/60 flex items-center justify-between rounded-md border p-2"
                        >
                            <div>
                                <p class="text-foreground font-medium">
                                    {{ addon.name }}
                                </p>
                                <p class="text-muted-foreground text-xs">
                                    {{
                                        formatMinor(
                                            addon.amount_minor,
                                            addon.currency,
                                        )
                                    }}
                                    /
                                    {{
                                        addon.interval === 'annual'
                                            ? 'year'
                                            : 'month'
                                    }}
                                </p>
                            </div>
                            <Button
                                v-if="canManage"
                                variant="ghost"
                                size="sm"
                                @click="addonToRemove = addon"
                            >
                                Remove
                            </Button>
                        </div>
                    </CardContent>
                </Card>
            </div>

            <Card>
                <CardHeader>
                    <CardTitle>Available add-ons</CardTitle>
                    <CardDescription>
                        Priced for your {{ subscription.billing_cycle }} cycle.
                        Add-ons unlock immediately; charges are prorated to your
                        billing date.
                    </CardDescription>
                </CardHeader>
                <CardContent>
                    <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                        <div
                            v-for="addon in catalogue"
                            :key="addon.id"
                            class="border-border/60 flex flex-col justify-between gap-3 rounded-lg border p-3"
                            :class="{
                                'ring-primary/40 ring-2':
                                    highlightedAddon === addon.key,
                            }"
                        >
                            <div>
                                <div
                                    class="flex items-center justify-between gap-2"
                                >
                                    <p class="text-foreground font-medium">
                                        {{ addon.name }}
                                    </p>
                                    <Badge
                                        v-if="addon.active"
                                        variant="secondary"
                                    >
                                        Active
                                    </Badge>
                                </div>
                                <p
                                    v-if="addon.description"
                                    class="text-muted-foreground mt-1 text-xs"
                                >
                                    {{ addon.description }}
                                </p>
                            </div>
                            <div
                                class="flex items-center justify-between gap-2"
                            >
                                <span
                                    class="text-foreground text-sm font-semibold"
                                >
                                    {{
                                        addon.amount_minor === null
                                            ? 'Unavailable'
                                            : formatMinor(
                                                  addon.amount_minor,
                                                  addon.currency,
                                              )
                                    }}
                                    <span
                                        class="text-muted-foreground text-xs font-normal"
                                    >
                                        /
                                        {{
                                            addon.interval === 'annual'
                                                ? 'year'
                                                : 'month'
                                        }}
                                    </span>
                                </span>
                                <Button
                                    v-if="
                                        canManage &&
                                        !addon.active &&
                                        addon.amount_minor !== null
                                    "
                                    size="sm"
                                    @click="addonToAdd = addon"
                                >
                                    Add
                                </Button>
                            </div>
                        </div>
                    </div>
                </CardContent>
            </Card>

            <div class="grid gap-4 lg:grid-cols-2">
                <Card>
                    <CardHeader>
                        <CardTitle>Plans</CardTitle>
                        <CardDescription>
                            Upgrades switch now with a prorated charge;
                            downgrades apply at your next renewal.
                        </CardDescription>
                    </CardHeader>
                    <CardContent class="space-y-2">
                        <div
                            v-for="plan in plans"
                            :key="plan.id"
                            class="border-border/60 flex items-center justify-between gap-3 rounded-md border p-3"
                        >
                            <div>
                                <p class="text-foreground text-sm font-medium">
                                    {{ plan.name }}
                                    <Badge
                                        v-if="plan.current"
                                        variant="secondary"
                                        class="ml-2"
                                    >
                                        Current
                                    </Badge>
                                </p>
                                <p class="text-muted-foreground text-xs">
                                    {{
                                        formatMinor(
                                            plan.amount_minor,
                                            plan.currency,
                                        )
                                    }}
                                    /
                                    {{
                                        plan.interval === 'annual'
                                            ? 'year'
                                            : 'month'
                                    }}
                                </p>
                            </div>
                            <Button
                                v-if="canManage && !plan.current"
                                variant="outline"
                                size="sm"
                                @click="openPlanDialog(plan)"
                            >
                                {{ plan.upgrade ? 'Upgrade' : 'Switch' }}
                            </Button>
                        </div>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle>Payments</CardTitle>
                        <CardDescription>
                            Pay online or by bank transfer, then tell us the
                            reference. We confirm transfers manually.
                        </CardDescription>
                    </CardHeader>
                    <CardContent class="space-y-2 text-sm">
                        <template v-if="payments.bank.account_number">
                            <p class="text-muted-foreground">Bank transfer</p>
                            <p class="text-foreground font-medium">
                                {{ payments.bank.bank }} ·
                                {{ payments.bank.account_name }}
                            </p>
                            <p class="text-foreground tabular-nums">
                                {{ payments.bank.account_number }}
                            </p>
                            <p class="text-muted-foreground text-xs">
                                {{ payments.bank.note }}
                            </p>
                        </template>
                        <p v-else class="text-muted-foreground">
                            Contact your account manager for payment details.
                        </p>
                    </CardContent>
                </Card>
            </div>

            <Card>
                <CardHeader>
                    <CardTitle>Invoices</CardTitle>
                    <CardDescription>
                        One invoice per billing period for this property.
                    </CardDescription>
                </CardHeader>
                <CardContent>
                    <p
                        v-if="invoices.length === 0"
                        class="text-muted-foreground py-4 text-sm"
                    >
                        No invoices yet.
                    </p>
                    <div v-else class="space-y-2">
                        <div
                            v-for="invoice in invoices"
                            :key="invoice.id"
                            class="border-border/60 rounded-lg border p-3"
                        >
                            <div
                                class="flex flex-wrap items-center justify-between gap-3"
                            >
                                <div>
                                    <p
                                        class="text-foreground text-sm font-medium"
                                    >
                                        {{ invoice.number }}
                                        <Badge
                                            :variant="
                                                invoiceVariant(invoice.status)
                                            "
                                            class="ml-2 capitalize"
                                        >
                                            {{ invoice.status }}
                                        </Badge>
                                    </p>
                                    <p class="text-muted-foreground text-xs">
                                        {{ formatDate(invoice.period_start) }} –
                                        {{ formatDate(invoice.period_end) }} ·
                                        due
                                        {{ formatDate(invoice.due_at) }}
                                    </p>
                                </div>
                                <div class="flex items-center gap-3">
                                    <span
                                        class="text-foreground text-sm font-semibold tabular-nums"
                                    >
                                        {{
                                            formatMinor(
                                                invoice.total_minor,
                                                invoice.currency,
                                            )
                                        }}
                                    </span>
                                    <Button
                                        v-if="
                                            canManage &&
                                            invoice.status === 'issued'
                                        "
                                        size="sm"
                                        @click="openPayment(invoice)"
                                    >
                                        Pay
                                    </Button>
                                </div>
                            </div>

                            <p
                                v-if="
                                    invoice.pending_intent ||
                                    invoice.pending_claim
                                "
                                class="text-muted-foreground mt-2 text-xs"
                            >
                                <template v-if="invoice.pending_intent">
                                    Checkout started with
                                    {{ invoice.pending_intent.provider }} —
                                    awaiting confirmation.
                                </template>
                                <template v-else-if="invoice.pending_claim">
                                    Transfer claim
                                    {{ invoice.pending_claim.reference }}
                                    awaiting confirmation.
                                </template>
                            </p>

                            <details class="mt-2">
                                <summary
                                    class="text-muted-foreground hover:text-foreground cursor-pointer text-xs"
                                >
                                    {{ invoice.lines.length }} line(s)
                                </summary>
                                <ul class="mt-2 space-y-1 text-xs">
                                    <li
                                        v-for="(line, index) in invoice.lines"
                                        :key="index"
                                        class="flex justify-between gap-3"
                                    >
                                        <span class="text-muted-foreground">
                                            {{ line.description }}
                                        </span>
                                        <span
                                            class="text-foreground tabular-nums"
                                        >
                                            {{
                                                formatMinor(
                                                    line.amount_minor,
                                                    invoice.currency,
                                                )
                                            }}
                                        </span>
                                    </li>
                                    <li
                                        class="border-border/60 flex justify-between gap-3 border-t pt-1"
                                    >
                                        <span class="text-muted-foreground"
                                            >VAT</span
                                        >
                                        <span
                                            class="text-foreground tabular-nums"
                                        >
                                            {{
                                                formatMinor(
                                                    invoice.tax_minor,
                                                    invoice.currency,
                                                )
                                            }}
                                        </span>
                                    </li>
                                </ul>
                            </details>
                        </div>
                    </div>
                </CardContent>
            </Card>

            <Card v-if="hotel.branches.length > 1">
                <CardHeader>
                    <CardTitle>Hotel statement</CardTitle>
                    <CardDescription>
                        Read-only roll-up across your properties. Total
                        outstanding:
                        {{
                            formatMinor(hotel.outstanding_minor, hotel.currency)
                        }}
                    </CardDescription>
                </CardHeader>
                <CardContent>
                    <table class="w-full text-left text-sm">
                        <thead
                            class="text-muted-foreground border-b text-xs uppercase"
                        >
                            <tr>
                                <th class="py-2 pr-4 font-medium">Property</th>
                                <th class="py-2 pr-4 font-medium">Plan</th>
                                <th class="py-2 pr-4 font-medium">Status</th>
                                <th class="py-2 text-right font-medium">
                                    Outstanding
                                </th>
                            </tr>
                        </thead>
                        <tbody class="divide-border/60 divide-y">
                            <tr v-for="item in hotel.branches" :key="item.id">
                                <td class="py-2 pr-4">
                                    {{ item.name }}
                                    <span
                                        v-if="item.current"
                                        class="text-muted-foreground text-xs"
                                    >
                                        (current)
                                    </span>
                                </td>
                                <td class="text-muted-foreground py-2 pr-4">
                                    {{ item.plan ?? '—' }}
                                </td>
                                <td
                                    class="text-muted-foreground py-2 pr-4 capitalize"
                                >
                                    {{ item.status ?? '—' }}
                                </td>
                                <td class="py-2 text-right tabular-nums">
                                    {{
                                        formatMinor(
                                            item.outstanding_minor,
                                            item.currency,
                                        )
                                    }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </CardContent>
            </Card>
        </template>

        <!-- Add add-on confirmation -->
        <Dialog
            :open="addonToAdd !== null"
            @update:open="(open) => !open && (addonToAdd = null)"
        >
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Add {{ addonToAdd?.name }}</DialogTitle>
                    <DialogDescription>
                        The feature unlocks immediately. You will be charged a
                        prorated amount for the rest of this billing period, and
                        the full price from your next invoice.
                    </DialogDescription>
                </DialogHeader>
                <DialogFooter>
                    <Button variant="outline" @click="addonToAdd = null">
                        Cancel
                    </Button>
                    <Button @click="confirmAdd">Confirm purchase</Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <!-- Remove add-on confirmation -->
        <Dialog
            :open="addonToRemove !== null"
            @update:open="(open) => !open && (addonToRemove = null)"
        >
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Remove {{ addonToRemove?.name }}</DialogTitle>
                    <DialogDescription>
                        The feature stops working immediately. Unused days are
                        not refunded; the charge simply stops from your next
                        invoice.
                    </DialogDescription>
                </DialogHeader>
                <DialogFooter>
                    <Button variant="outline" @click="addonToRemove = null">
                        Cancel
                    </Button>
                    <Button variant="destructive" @click="confirmRemove">
                        Remove add-on
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <!-- Plan change -->
        <Dialog
            :open="planTarget !== null"
            @update:open="(open) => !open && (planTarget = null)"
        >
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Change to {{ planTarget?.name }}</DialogTitle>
                    <DialogDescription>
                        Switch now for a prorated charge (or credit) for the
                        rest of this period, or wait until your next billing
                        date.
                    </DialogDescription>
                </DialogHeader>
                <p class="text-muted-foreground text-sm">
                    New price:
                    {{
                        planTarget
                            ? formatMinor(
                                  planTarget.amount_minor,
                                  planTarget.currency,
                              )
                            : ''
                    }}
                    / {{ planTarget?.interval === 'annual' ? 'year' : 'month' }}
                </p>
                <DialogFooter class="gap-2">
                    <Button variant="outline" @click="planTarget = null">
                        Cancel
                    </Button>
                    <Button
                        variant="secondary"
                        @click="submitPlan('end_of_cycle')"
                    >
                        At next renewal
                    </Button>
                    <Button @click="submitPlan('immediate')">Switch now</Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <!-- Payment -->
        <Dialog
            :open="paymentInvoice !== null"
            @update:open="(open) => !open && (paymentInvoice = null)"
        >
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>
                        Pay {{ paymentInvoice?.number }}
                    </DialogTitle>
                    <DialogDescription>
                        {{
                            paymentInvoice
                                ? formatMinor(
                                      paymentInvoice.total_minor,
                                      paymentInvoice.currency,
                                  )
                                : ''
                        }}
                        due {{ formatDate(paymentInvoice?.due_at ?? null) }}.
                    </DialogDescription>
                </DialogHeader>

                <div class="space-y-4">
                    <div v-if="payments.providers.length > 0" class="space-y-2">
                        <Label>Pay online</Label>
                        <div class="flex flex-wrap gap-2">
                            <Button
                                v-for="provider in payments.providers"
                                :key="provider"
                                size="sm"
                                :variant="
                                    checkoutProvider === provider
                                        ? 'default'
                                        : 'outline'
                                "
                                class="capitalize"
                                @click="checkoutProvider = provider"
                            >
                                {{ provider }}
                            </Button>
                        </div>
                        <Button
                            class="w-full"
                            :disabled="checkoutProvider === ''"
                            @click="payOnline"
                        >
                            Continue to checkout
                        </Button>
                    </div>

                    <div class="border-border/60 space-y-3 border-t pt-4">
                        <Label>I've paid by bank transfer</Label>
                        <div class="space-y-2">
                            <Input
                                v-model="claimForm.reference"
                                placeholder="Transfer reference"
                            />
                            <p
                                v-if="claimForm.errors.reference"
                                class="text-destructive text-xs"
                            >
                                {{ claimForm.errors.reference }}
                            </p>
                            <Input
                                v-model.number="claimForm.amount_minor"
                                type="number"
                                placeholder="Amount in minor units"
                            />
                            <p
                                v-if="claimForm.errors.amount_minor"
                                class="text-destructive text-xs"
                            >
                                {{ claimForm.errors.amount_minor }}
                            </p>
                            <Input v-model="claimForm.paid_on" type="date" />
                            <Input
                                v-model="claimForm.note"
                                placeholder="Note (optional)"
                            />
                            <p
                                v-if="claimForm.errors.payment"
                                class="text-destructive text-xs"
                            >
                                {{ claimForm.errors.payment }}
                            </p>
                            <Button
                                variant="secondary"
                                class="w-full"
                                :disabled="claimForm.processing"
                                @click="submitClaim"
                            >
                                Submit transfer claim
                            </Button>
                        </div>
                    </div>
                </div>
            </DialogContent>
        </Dialog>
    </div>
</template>
