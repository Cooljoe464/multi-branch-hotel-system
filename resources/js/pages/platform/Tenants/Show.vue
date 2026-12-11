<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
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

interface BranchSubscription {
    id: number;
    status: string;
    plan_key: string;
    plan_name: string;
    plan_version?: number | null;
    billing_cycle?: string;
    amount_minor?: number | null;
    currency?: string | null;
    current_period_ends_at?: string | null;
    scheduled_plan_key?: string | null;
    scheduled_plan_name?: string | null;
}

interface BranchAddon {
    id: number;
    name: string;
    price_minor: number;
    currency: string;
}

interface BranchRow {
    id: number;
    name: string;
    code: string;
    city: string | null;
    is_active: boolean;
    subscription: BranchSubscription | null;
    addons: BranchAddon[];
}

interface HotelRow {
    id: number;
    name: string;
    status: string;
    billing_email: string | null;
    branches: BranchRow[];
    subscription: {
        id: number | null;
        status: string;
        plan_key: string;
        plan_name: string;
    } | null;
}

interface AddonCatalogRow {
    id: number;
    name: string;
    prices: { interval: string; amount_minor: number; currency: string }[];
}

interface ApprovalRow {
    id: number;
    action: string;
    created_at: string | null;
}

const props = defineProps<{
    tenant: HotelRow;
    plans: { id: number; key: string; name: string }[];
    addons: AddonCatalogRow[];
    approvals?: ApprovalRow[];
    isGlobalAdmin?: boolean;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Hotels', href: '/platform/tenants' },
            { title: 'Branches', href: '#' },
        ],
    },
});

const planTarget = ref<BranchRow | null>(null);
const planForm = useForm({
    plan_id: '' as string | number,
    mode: 'immediate' as 'immediate' | 'end_of_cycle',
    approval_request_id: '' as string | number,
    reason: '',
});

const addonTarget = ref<BranchRow | null>(null);
const addonForm = useForm({
    addon_id: '' as string | number,
    approval_request_id: '' as string | number,
    reason: '',
});

const branchCount = computed(() => props.tenant.branches.length);

function formatMinor(amountMinor: number, currency: string): string {
    return `${currency} ${(amountMinor / 100).toLocaleString(undefined, {
        minimumFractionDigits: 2,
    })}`;
}

function planPriceLabel(branch: BranchRow): string {
    const subscription = branch.subscription;

    if (!subscription?.amount_minor || !subscription.currency) {
        return '—';
    }

    return `${formatMinor(subscription.amount_minor, subscription.currency)}/${subscription.billing_cycle ?? 'monthly'}`;
}

function openPlan(branch: BranchRow): void {
    planTarget.value = branch;
    planForm.plan_id = '';
    planForm.mode = 'immediate';
    planForm.approval_request_id = props.approvals?.[0]?.id ?? '';
    planForm.reason = '';
}

function submitPlan(): void {
    if (!planTarget.value) return;
    planForm
        .transform((data) => ({
            plan_id: Number(data.plan_id),
            mode: data.mode,
            ...(data.approval_request_id
                ? { approval_request_id: Number(data.approval_request_id) }
                : {}),
            reason: data.reason,
        }))
        .post(`/platform/branches/${planTarget.value.id}/plan`, {
            onSuccess: () => {
                planTarget.value = null;
                planForm.reset();
            },
        });
}

function openAddon(branch: BranchRow): void {
    addonTarget.value = branch;
    addonForm.addon_id = '';
    addonForm.approval_request_id = props.approvals?.[0]?.id ?? '';
    addonForm.reason = '';
}

function submitAddon(): void {
    if (!addonTarget.value) return;
    addonForm
        .transform((data) => ({
            addon_id: Number(data.addon_id),
            ...(data.approval_request_id
                ? { approval_request_id: Number(data.approval_request_id) }
                : {}),
            reason: data.reason,
        }))
        .post(`/platform/branches/${addonTarget.value.id}/addons`, {
            onSuccess: () => {
                addonTarget.value = null;
                addonForm.reset();
            },
        });
}

function removeAddon(branch: BranchRow, addon: BranchAddon): void {
    if (!window.confirm(`Remove ${addon.name} from ${branch.name}?`)) {
        return;
    }

    router.delete(`/platform/branches/${branch.id}/addons/${addon.id}`);
}

function cancelScheduled(branch: BranchRow): void {
    router.delete(`/platform/branches/${branch.id}/scheduled-plan`);
}
</script>

<template>
    <Head :title="tenant.name" />

    <div class="flex h-full flex-1 flex-col gap-6 p-4 md:p-6">
        <header
            class="border-border/60 flex flex-col justify-between gap-4 border-b pb-4 sm:flex-row sm:items-center"
        >
            <div>
                <Link
                    href="/platform/tenants"
                    class="text-muted-foreground text-xs font-medium hover:underline"
                >
                    ← All hotels
                </Link>
                <h1
                    class="text-foreground mt-1 text-2xl font-bold tracking-tight"
                >
                    {{ tenant.name }}
                </h1>
                <p class="text-muted-foreground mt-0.5 text-sm">
                    {{ branchCount }}
                    {{ branchCount === 1 ? 'branch' : 'branches' }}
                    · {{ tenant.subscription?.plan_name ?? 'No plans yet' }}
                </p>
            </div>
            <div class="flex items-center gap-2">
                <Link
                    :href="`/platform/tenants/${tenant.id}/statement`"
                    class="border-border bg-card text-foreground hover:bg-muted inline-flex items-center rounded-md border px-3 py-1.5 text-sm font-medium"
                >
                    Consolidated statement
                </Link>
                <Badge variant="outline">{{ tenant.status }}</Badge>
            </div>
        </header>

        <MfaRequiredBanner
            action="Assigning branch plans, changing add-ons, and cancelling scheduled changes"
        />

        <ChartCard
            title="Branches"
            subtitle="Each branch pays for its own plan and add-ons"
        >
            <div
                v-if="tenant.branches.length === 0"
                class="text-muted-foreground py-8 text-sm"
            >
                This hotel has no branches yet.
            </div>

            <template v-else>
                <!-- Desktop Table -->
                <div class="hidden overflow-x-auto md:block">
                    <table class="w-full text-left text-sm">
                        <thead
                            class="text-muted-foreground border-b text-xs uppercase"
                        >
                            <tr>
                                <th class="py-2.5 pr-4 font-medium">Branch</th>
                                <th class="py-2.5 pr-4 font-medium">Status</th>
                                <th class="py-2.5 pr-4 font-medium">Plan</th>
                                <th class="py-2.5 pr-4 font-medium">Add-ons</th>
                                <th class="py-2.5 text-right font-medium">
                                    Actions
                                </th>
                            </tr>
                        </thead>
                        <tbody class="divide-border/60 divide-y">
                            <tr
                                v-for="branch in tenant.branches"
                                :key="branch.id"
                            >
                                <td class="py-3 pr-4">
                                    <p class="text-foreground font-medium">
                                        {{ branch.name }}
                                    </p>
                                    <p class="text-muted-foreground text-xs">
                                        {{ branch.code }}
                                        <span v-if="branch.city">
                                            · {{ branch.city }}</span
                                        >
                                    </p>
                                </td>
                                <td class="py-3 pr-4">
                                    <Badge variant="outline">
                                        {{
                                            branch.subscription?.status ??
                                            'not metered'
                                        }}
                                    </Badge>
                                </td>
                                <td class="text-muted-foreground py-3 pr-4">
                                    <p class="text-foreground font-medium">
                                        {{
                                            branch.subscription?.plan_name ??
                                            '—'
                                        }}
                                        <span
                                            v-if="
                                                branch.subscription
                                                    ?.plan_version
                                            "
                                            class="text-muted-foreground text-xs font-normal"
                                        >
                                            v{{
                                                branch.subscription.plan_version
                                            }}
                                        </span>
                                    </p>
                                    <p class="text-xs tabular-nums">
                                        {{ planPriceLabel(branch) }}
                                    </p>
                                    <div
                                        v-if="
                                            branch.subscription
                                                ?.scheduled_plan_name
                                        "
                                        class="flex flex-wrap items-center gap-1.5 pt-1 text-xs"
                                    >
                                        <Badge variant="secondary">
                                            Scheduled:
                                            {{
                                                branch.subscription
                                                    .scheduled_plan_name
                                            }}
                                        </Badge>
                                        <button
                                            type="button"
                                            class="text-destructive hover:underline"
                                            @click="cancelScheduled(branch)"
                                        >
                                            Cancel
                                        </button>
                                    </div>
                                </td>
                                <td class="py-3 pr-4">
                                    <div class="flex flex-wrap gap-1.5">
                                        <Badge
                                            v-for="addon in branch.addons"
                                            :key="addon.id"
                                            variant="secondary"
                                            class="gap-1"
                                        >
                                            {{ addon.name }}
                                            <button
                                                type="button"
                                                class="text-destructive ml-1 hover:underline"
                                                :aria-label="`Remove ${addon.name}`"
                                                @click="
                                                    removeAddon(branch, addon)
                                                "
                                            >
                                                ×
                                            </button>
                                        </Badge>
                                        <span
                                            v-if="branch.addons.length === 0"
                                            class="text-muted-foreground text-xs"
                                        >
                                            None
                                        </span>
                                    </div>
                                </td>
                                <td class="py-3 text-right">
                                    <div
                                        class="flex flex-wrap justify-end gap-2"
                                    >
                                        <Button
                                            size="sm"
                                            variant="outline"
                                            @click="openPlan(branch)"
                                        >
                                            Change plan
                                        </Button>
                                        <Button
                                            size="sm"
                                            @click="openAddon(branch)"
                                        >
                                            Add add-on
                                        </Button>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Mobile Cards -->
                <div class="grid gap-3 md:hidden">
                    <div
                        v-for="branch in tenant.branches"
                        :key="branch.id"
                        class="border-border/60 bg-muted/20 space-y-3 rounded-xl border p-3.5"
                    >
                        <div class="flex items-start justify-between gap-2">
                            <div>
                                <p
                                    class="text-foreground text-sm font-semibold"
                                >
                                    {{ branch.name }}
                                </p>
                                <p class="text-muted-foreground text-xs">
                                    {{
                                        branch.subscription?.plan_name ??
                                        'No plan'
                                    }}
                                    · {{ planPriceLabel(branch) }}
                                </p>
                            </div>
                            <Badge variant="outline">
                                {{
                                    branch.subscription?.status ?? 'not metered'
                                }}
                            </Badge>
                        </div>

                        <div class="flex flex-wrap gap-1.5">
                            <Badge
                                v-for="addon in branch.addons"
                                :key="addon.id"
                                variant="secondary"
                                class="gap-1"
                            >
                                {{ addon.name }}
                                <button
                                    type="button"
                                    class="text-destructive ml-1 hover:underline"
                                    @click="removeAddon(branch, addon)"
                                >
                                    ×
                                </button>
                            </Badge>
                            <span
                                v-if="branch.addons.length === 0"
                                class="text-muted-foreground text-xs"
                            >
                                No add-ons
                            </span>
                        </div>

                        <div class="flex gap-2">
                            <Button
                                size="sm"
                                variant="outline"
                                class="flex-1"
                                @click="openPlan(branch)"
                            >
                                Change plan
                            </Button>
                            <Button
                                size="sm"
                                class="flex-1"
                                @click="openAddon(branch)"
                            >
                                Add add-on
                            </Button>
                        </div>
                    </div>
                </div>
            </template>
        </ChartCard>

        <!-- Dialog: Change branch plan -->
        <Dialog
            :open="planTarget !== null"
            @update:open="(val) => !val && (planTarget = null)"
        >
            <DialogContent>
                <DialogHeader>
                    <DialogTitle
                        >Change plan · {{ planTarget?.name }}</DialogTitle
                    >
                    <DialogDescription>
                        {{
                            isGlobalAdmin
                                ? 'Select a plan and enter an audit reason.'
                                : 'Select a plan and an approved second-approver request.'
                        }}
                    </DialogDescription>
                </DialogHeader>
                <form class="space-y-4" @submit.prevent="submitPlan">
                    <div class="grid gap-2">
                        <Label for="branch-plan-select">Target Plan</Label>
                        <select
                            id="branch-plan-select"
                            v-model="planForm.plan_id"
                            class="border-input bg-background text-foreground rounded-md border px-3 py-2 text-sm"
                            required
                        >
                            <option value="" disabled>Select a plan…</option>
                            <option
                                v-for="plan in plans"
                                :key="plan.id"
                                :value="plan.id"
                            >
                                {{ plan.name }}
                            </option>
                        </select>
                    </div>
                    <div class="grid gap-2">
                        <Label for="branch-plan-mode">Change Timing</Label>
                        <select
                            id="branch-plan-mode"
                            v-model="planForm.mode"
                            class="border-input bg-background text-foreground rounded-md border px-3 py-2 text-sm"
                        >
                            <option value="immediate">Immediate</option>
                            <option value="end_of_cycle">
                                End of billing cycle
                            </option>
                        </select>
                    </div>
                    <div v-if="!isGlobalAdmin" class="grid gap-2">
                        <Label for="branch-plan-approval"
                            >Approved Request</Label
                        >
                        <select
                            id="branch-plan-approval"
                            v-model="planForm.approval_request_id"
                            class="border-input bg-background text-foreground rounded-md border px-3 py-2 text-sm"
                            required
                        >
                            <option value="" disabled>
                                Select an approved request…
                            </option>
                            <option
                                v-for="app in approvals ?? []"
                                :key="app.id"
                                :value="app.id"
                            >
                                #{{ app.id }} · {{ app.action }}
                            </option>
                        </select>
                    </div>
                    <div class="grid gap-2">
                        <Label for="branch-plan-reason">Audit Reason</Label>
                        <Input
                            id="branch-plan-reason"
                            v-model="planForm.reason"
                            placeholder="Upgrading the Lekki branch"
                            required
                        />
                    </div>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            @click="planTarget = null"
                        >
                            Cancel
                        </Button>
                        <Button
                            type="submit"
                            :disabled="
                                planForm.processing ||
                                !planForm.plan_id ||
                                (!isGlobalAdmin &&
                                    !planForm.approval_request_id)
                            "
                        >
                            Save Plan
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>

        <!-- Dialog: Add add-on -->
        <Dialog
            :open="addonTarget !== null"
            @update:open="(val) => !val && (addonTarget = null)"
        >
            <DialogContent>
                <DialogHeader>
                    <DialogTitle
                        >Add add-on · {{ addonTarget?.name }}</DialogTitle
                    >
                    <DialogDescription>
                        Add-ons are billed to this branch at its current billing
                        cycle.
                    </DialogDescription>
                </DialogHeader>
                <form class="space-y-4" @submit.prevent="submitAddon">
                    <div class="grid gap-2">
                        <Label for="branch-addon-select">Add-on</Label>
                        <select
                            id="branch-addon-select"
                            v-model="addonForm.addon_id"
                            class="border-input bg-background text-foreground rounded-md border px-3 py-2 text-sm"
                            required
                        >
                            <option value="" disabled>Select an add-on…</option>
                            <option
                                v-for="addon in addons"
                                :key="addon.id"
                                :value="addon.id"
                            >
                                {{ addon.name }}
                            </option>
                        </select>
                    </div>
                    <div v-if="!isGlobalAdmin" class="grid gap-2">
                        <Label for="branch-addon-approval"
                            >Approved Request</Label
                        >
                        <select
                            id="branch-addon-approval"
                            v-model="addonForm.approval_request_id"
                            class="border-input bg-background text-foreground rounded-md border px-3 py-2 text-sm"
                            required
                        >
                            <option value="" disabled>
                                Select an approved request…
                            </option>
                            <option
                                v-for="app in approvals ?? []"
                                :key="app.id"
                                :value="app.id"
                            >
                                #{{ app.id }} · {{ app.action }}
                            </option>
                        </select>
                    </div>
                    <div class="grid gap-2">
                        <Label for="branch-addon-reason">Audit Reason</Label>
                        <Input
                            id="branch-addon-reason"
                            v-model="addonForm.reason"
                            placeholder="Customer purchased Wi-Fi vouchers"
                            required
                        />
                    </div>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            @click="addonTarget = null"
                        >
                            Cancel
                        </Button>
                        <Button
                            type="submit"
                            :disabled="
                                addonForm.processing ||
                                !addonForm.addon_id ||
                                (!isGlobalAdmin &&
                                    !addonForm.approval_request_id)
                            "
                        >
                            Add Add-on
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </div>
</template>
