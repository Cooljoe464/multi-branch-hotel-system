<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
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
import ChartCard from '@/components/analytics/ChartCard.vue';
import MfaRequiredBanner from '@/components/MfaRequiredBanner.vue';

interface TenantRow {
    id: number;
    name: string;
    billing_email: string | null;
    branches_count: number;
    subscription: {
        id: number;
        status: string;
        plan_key: string;
        plan_name: string;
        plan_version?: number | null;
        plan_price?: {
            id: number;
            amount_minor: number;
            currency: string;
            interval: string;
        } | null;
        current_period_ends_at?: string | null;
        scheduled_plan_key?: string | null;
        scheduled_plan_name?: string | null;
        scheduled_change_at?: string | null;
    } | null;
}

interface OpenInvoice {
    id: number;
    tenant_id: number;
    number: string;
    currency: string;
    total_minor: number;
    due_at: string;
}

interface ApprovalRow {
    id: number;
    action: string;
    created_at: string | null;
}

interface PaymentClaimRow {
    id: number;
    invoice_id: number;
    invoice_number: string | null;
    branch: string | null;
    reference: string;
    amount_minor: number;
    currency: string;
    invoice_total_minor: number | null;
    paid_on: string | null;
    note: string | null;
    submitted_at: string | null;
}

const props = defineProps<{
    tenants: TenantRow[];
    openInvoices: OpenInvoice[];
    approvals?: ApprovalRow[];
    paymentClaims?: PaymentClaimRow[];
    isGlobalAdmin?: boolean;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: '/dashboard' },
            { title: 'Subscriptions', href: '#' },
        ],
    },
});

function cancelScheduledPlan(tenantId: number): void {
    router.delete(`/platform/tenants/${tenantId}/scheduled-plan`);
}

const paymentTarget = ref<OpenInvoice | null>(null);
const recordPaymentForm = useForm({
    payment_reference: '',
    reason: '',
});

function openRecordPayment(invoice: OpenInvoice): void {
    paymentTarget.value = invoice;
    recordPaymentForm.payment_reference = '';
    recordPaymentForm.reason = '';
}

function submitRecordPayment(): void {
    if (!paymentTarget.value) return;
    const invoice = paymentTarget.value;
    recordPaymentForm
        .transform((data) => ({
            payment_reference: data.payment_reference,
            amount_minor: invoice.total_minor,
            currency: invoice.currency,
            reason: data.reason,
        }))
        .post(`/platform/invoices/${invoice.id}/payments`, {
            onSuccess: () => {
                paymentTarget.value = null;
                recordPaymentForm.reset();
            },
        });
}

function formatMinor(amountMinor: number, currency: string): string {
    return `${currency} ${(amountMinor / 100).toLocaleString(undefined, {
        minimumFractionDigits: 2,
    })}`;
}

const claimTarget = ref<PaymentClaimRow | null>(null);
const claimAction = ref<'confirm' | 'reject'>('confirm');
const claimReason = ref('');

function openClaim(claim: PaymentClaimRow, action: 'confirm' | 'reject'): void {
    claimTarget.value = claim;
    claimAction.value = action;
    claimReason.value =
        action === 'confirm'
            ? 'Bank transfer matched to invoice'
            : 'Transfer could not be matched';
}

function submitClaimDecision(): void {
    if (!claimTarget.value) {
        return;
    }

    const url = `/platform/billing-claims/${claimTarget.value.id}/${claimAction.value}`;

    router.post(
        url,
        { reason: claimReason.value },
        {
            preserveScroll: true,
            onSuccess: () => {
                claimTarget.value = null;
                claimReason.value = '';
            },
        },
    );
}
</script>

<template>
    <Head title="Subscriptions" />

    <div class="flex h-full flex-1 flex-col gap-6 p-4 md:p-6">
        <header
            class="border-border/60 flex flex-col justify-between gap-4 border-b pb-4 sm:flex-row sm:items-center"
        >
            <div>
                <h1 class="text-foreground text-2xl font-bold tracking-tight">
                    Subscriptions
                </h1>
                <p class="text-muted-foreground mt-0.5 text-sm">
                    Plans and status per hotel. Each branch owns its plan and
                    add-ons; open a hotel to manage them.
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <Link
                    href="/platform/catalog"
                    class="border-border/60 bg-card/95 hover:bg-muted/70 text-foreground inline-flex items-center rounded-lg border px-3 py-1.5 text-xs font-medium transition-colors"
                >
                    Catalog &amp; Approvals
                </Link>
                <span
                    class="bg-muted/70 text-muted-foreground border-border/60 inline-flex items-center rounded-full border px-3 py-1 text-xs font-medium tabular-nums"
                >
                    {{ openInvoices.length }} open invoice(s)
                </span>
            </div>
        </header>

        <MfaRequiredBanner
            action="Assigning plans, cancelling scheduled changes, granting overrides, and recording payments"
        />

        <ChartCard
            title="Tenants &amp; Plans"
            subtitle="Assign or update tenant subscription plans with dual-control approval"
            class="delay-75"
        >
            <div
                v-if="tenants.length === 0"
                class="text-muted-foreground py-8 text-sm"
            >
                No tenants found.
            </div>

            <template v-else>
                <!-- Desktop Table -->
                <div class="hidden overflow-x-auto md:block">
                    <table class="w-full text-left text-sm">
                        <thead
                            class="text-muted-foreground border-b text-xs uppercase"
                        >
                            <tr>
                                <th class="py-2.5 pr-4 font-medium">Hotel</th>
                                <th class="py-2.5 pr-4 font-medium">Status</th>
                                <th class="py-2.5 pr-4 font-medium">Plan</th>
                                <th class="py-2.5 text-right font-medium">
                                    Branches
                                </th>
                            </tr>
                        </thead>
                        <tbody class="divide-border/60 divide-y">
                            <tr v-for="tenant in tenants" :key="tenant.id">
                                <td class="py-3 pr-4 font-medium">
                                    <Link
                                        :href="`/platform/tenants/${tenant.id}`"
                                        class="hover:text-primary underline-offset-4 hover:underline"
                                    >
                                        {{ tenant.name }}
                                    </Link>
                                </td>
                                <td class="py-3 pr-4">
                                    <Badge variant="outline">
                                        {{
                                            tenant.subscription?.status ??
                                            'not metered'
                                        }}
                                    </Badge>
                                </td>
                                <td class="text-muted-foreground py-3 pr-4">
                                    <div class="space-y-0.5">
                                        <p class="text-foreground font-medium">
                                            {{
                                                tenant.subscription
                                                    ?.plan_name ?? '—'
                                            }}
                                            <span
                                                v-if="
                                                    tenant.subscription
                                                        ?.plan_version
                                                "
                                                class="text-muted-foreground text-xs font-normal"
                                            >
                                                v{{
                                                    tenant.subscription
                                                        .plan_version
                                                }}
                                            </span>
                                        </p>
                                        <p
                                            v-if="
                                                tenant.subscription?.plan_price
                                            "
                                            class="text-xs tabular-nums"
                                        >
                                            Pinned:
                                            {{
                                                formatMinor(
                                                    tenant.subscription
                                                        .plan_price
                                                        .amount_minor,
                                                    tenant.subscription
                                                        .plan_price.currency,
                                                )
                                            }}/{{
                                                tenant.subscription.plan_price
                                                    .interval
                                            }}
                                        </p>
                                        <div
                                            v-if="
                                                tenant.subscription
                                                    ?.scheduled_plan_name
                                            "
                                            class="flex flex-wrap items-center gap-1.5 pt-1 text-xs"
                                        >
                                            <Badge variant="secondary">
                                                Scheduled:
                                                {{
                                                    tenant.subscription
                                                        .scheduled_plan_name
                                                }}
                                                on
                                                {{
                                                    tenant.subscription
                                                        .scheduled_change_at
                                                }}
                                            </Badge>
                                            <button
                                                type="button"
                                                class="text-destructive hover:underline"
                                                @click="
                                                    cancelScheduledPlan(
                                                        tenant.id,
                                                    )
                                                "
                                            >
                                                Cancel
                                            </button>
                                        </div>
                                    </div>
                                </td>
                                <td class="py-3 text-right">
                                    <Link
                                        :href="`/platform/tenants/${tenant.id}`"
                                        class="border-border/60 bg-card/95 hover:bg-muted/70 text-foreground inline-flex items-center rounded-lg border px-3 py-1.5 text-xs font-medium transition-colors"
                                    >
                                        {{ tenant.branches_count }}
                                        {{
                                            tenant.branches_count === 1
                                                ? 'branch'
                                                : 'branches'
                                        }}
                                    </Link>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Mobile Cards -->
                <div class="grid gap-3 md:hidden">
                    <div
                        v-for="tenant in tenants"
                        :key="tenant.id"
                        class="border-border/60 bg-muted/20 space-y-3 rounded-xl border p-3.5"
                    >
                        <div class="flex items-start justify-between gap-2">
                            <div>
                                <p
                                    class="text-foreground text-sm font-semibold"
                                >
                                    {{ tenant.name }}
                                </p>
                                <p class="text-muted-foreground text-xs">
                                    Plan:
                                    {{ tenant.subscription?.plan_name ?? '—' }}
                                </p>
                            </div>
                            <Badge variant="outline">
                                {{
                                    tenant.subscription?.status ?? 'not metered'
                                }}
                            </Badge>
                        </div>

                        <Link
                            :href="`/platform/tenants/${tenant.id}`"
                            class="border-border/60 bg-card/95 hover:bg-muted/70 text-foreground inline-flex w-full items-center justify-center rounded-lg border px-3 py-1.5 text-xs font-medium transition-colors"
                        >
                            Manage {{ tenant.branches_count }}
                            {{
                                tenant.branches_count === 1
                                    ? 'branch'
                                    : 'branches'
                            }}
                        </Link>
                    </div>
                </div>
            </template>
        </ChartCard>

        <ChartCard
            title="Unpaid invoices"
            subtitle="Outstanding tenant invoices awaiting payment reconciliation"
            class="delay-150"
        >
            <p
                v-if="openInvoices.length === 0"
                class="text-muted-foreground py-4 text-sm"
            >
                Nothing outstanding.
            </p>
            <ul v-else class="divide-border/60 divide-y">
                <li
                    v-for="invoice in openInvoices"
                    :key="invoice.id"
                    class="flex flex-col justify-between gap-3 py-3 text-sm sm:flex-row sm:items-center"
                >
                    <div class="space-y-0.5">
                        <p class="text-foreground font-medium tabular-nums">
                            {{ invoice.number }} ·
                            {{
                                formatMinor(
                                    invoice.total_minor,
                                    invoice.currency,
                                )
                            }}
                        </p>
                        <p class="text-muted-foreground text-xs tabular-nums">
                            Due: {{ invoice.due_at }}
                        </p>
                    </div>
                    <Button
                        size="sm"
                        class="w-full sm:w-auto"
                        :disabled="recordPaymentForm.processing"
                        @click="openRecordPayment(invoice)"
                    >
                        Record payment
                    </Button>
                </li>
            </ul>
        </ChartCard>

        <ChartCard
            title="Bank transfer claims"
            subtitle="Tenant-reported transfers awaiting confirmation"
            class="delay-200"
        >
            <p
                v-if="!paymentClaims || paymentClaims.length === 0"
                class="text-muted-foreground py-4 text-sm"
            >
                No claims awaiting review.
            </p>
            <ul v-else class="divide-border/60 divide-y">
                <li
                    v-for="claim in paymentClaims"
                    :key="claim.id"
                    class="flex flex-col justify-between gap-3 py-3 text-sm sm:flex-row sm:items-center"
                >
                    <div class="space-y-0.5">
                        <p class="text-foreground font-medium tabular-nums">
                            {{ claim.invoice_number }} · {{ claim.branch }} ·
                            {{
                                formatMinor(claim.amount_minor, claim.currency)
                            }}
                        </p>
                        <p class="text-muted-foreground text-xs">
                            Ref {{ claim.reference }} · paid
                            {{ claim.paid_on }}
                            <span v-if="claim.note"> · {{ claim.note }}</span>
                        </p>
                    </div>
                    <div class="flex gap-2">
                        <Button
                            size="sm"
                            variant="outline"
                            @click="openClaim(claim, 'reject')"
                        >
                            Reject
                        </Button>
                        <Button size="sm" @click="openClaim(claim, 'confirm')">
                            Confirm
                        </Button>
                    </div>
                </li>
            </ul>
        </ChartCard>

        <!-- Dialog: Review transfer claim -->
        <Dialog
            :open="claimTarget !== null"
            @update:open="(val) => !val && (claimTarget = null)"
        >
            <DialogContent>
                <DialogHeader>
                    <DialogTitle class="capitalize">
                        {{ claimAction }} transfer claim
                    </DialogTitle>
                    <DialogDescription v-if="claimTarget">
                        {{ claimTarget.invoice_number }} · Ref
                        {{ claimTarget.reference }} ·
                        {{
                            formatMinor(
                                claimTarget.amount_minor,
                                claimTarget.currency,
                            )
                        }}
                    </DialogDescription>
                </DialogHeader>
                <div class="grid gap-2">
                    <Label for="claim-reason">Audit Reason</Label>
                    <Input id="claim-reason" v-model="claimReason" required />
                </div>
                <DialogFooter>
                    <Button variant="outline" @click="claimTarget = null">
                        Cancel
                    </Button>
                    <Button
                        :variant="
                            claimAction === 'reject' ? 'destructive' : 'default'
                        "
                        @click="submitClaimDecision"
                    >
                        {{
                            claimAction === 'confirm'
                                ? 'Confirm payment'
                                : 'Reject claim'
                        }}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <!-- Dialog: Record Payment -->
        <Dialog
            :open="paymentTarget !== null"
            @update:open="(val) => !val && (paymentTarget = null)"
        >
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>
                        Record Payment · {{ paymentTarget?.number }}
                    </DialogTitle>
                    <DialogDescription v-if="paymentTarget">
                        Amount:
                        {{
                            formatMinor(
                                paymentTarget.total_minor,
                                paymentTarget.currency,
                            )
                        }}
                    </DialogDescription>
                </DialogHeader>
                <form class="space-y-4" @submit.prevent="submitRecordPayment">
                    <div class="grid gap-2">
                        <Label for="payment-ref">Payment Reference</Label>
                        <Input
                            id="payment-ref"
                            v-model="recordPaymentForm.payment_reference"
                            placeholder="TXN-2026-0001"
                            required
                        />
                    </div>
                    <div class="grid gap-2">
                        <Label for="payment-reason">Audit Reason</Label>
                        <Input
                            id="payment-reason"
                            v-model="recordPaymentForm.reason"
                            placeholder="Bank transfer verified"
                            required
                        />
                    </div>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            @click="paymentTarget = null"
                        >
                            Cancel
                        </Button>
                        <Button
                            type="submit"
                            :disabled="recordPaymentForm.processing"
                        >
                            Record Payment
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </div>
</template>
