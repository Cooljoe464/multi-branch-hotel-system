<script setup lang="ts">
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import ChartCard from '@/components/analytics/ChartCard.vue';
import KpiCard from '@/components/analytics/KpiCard.vue';
import MfaRequiredBanner from '@/components/MfaRequiredBanner.vue';

interface TenantSubscription {
    id: number;
    status: string;
    plan_key: string;
    plan_name: string;
}

interface TenantRow {
    id: number;
    name: string;
    status: string;
    status_reason: string | null;
    suspended_at: string | null;
    cancelled_at: string | null;
    deletion_requested_at: string | null;
    branches_count: number;
    subscription: TenantSubscription | null;
}

const page = usePage();
const tenants = computed<TenantRow[]>(
    () => (page.props.tenants ?? []) as TenantRow[],
);

const activeCount = computed(
    () => tenants.value.filter((t) => t.status === 'active').length,
);
const trialingCount = computed(
    () => tenants.value.filter((t) => t.status === 'trialing').length,
);
const suspendedCount = computed(
    () => tenants.value.filter((t) => t.status === 'suspended').length,
);

const lifecycleForm = useForm();

function lifecycle(
    tenantId: number,
    action: string,
    payload: Record<string, string | number> = {},
): void {
    lifecycleForm
        .transform(() => payload)
        .post(`/platform/tenants/${tenantId}/${action}`);
}

function suspend(tenant: TenantRow): void {
    lifecycle(tenant.id, 'suspend', {
        reason: window.prompt('Reason for suspension (required)') ?? '',
    });
}

function reactivate(tenant: TenantRow): void {
    lifecycle(tenant.id, 'reactivate');
}

function cancel(tenant: TenantRow): void {
    lifecycle(tenant.id, 'cancel', {
        reason: window.prompt('Reason for cancellation (required)') ?? '',
    });
}

function requestDeletion(tenant: TenantRow): void {
    lifecycle(tenant.id, 'deletion', {
        reason: window.prompt('Reason for deletion request (required)') ?? '',
    });
}
</script>

<template>
    <Head title="Tenants" />

    <div class="flex h-full flex-1 flex-col gap-6 p-4 md:p-6">
        <div
            class="border-border/60 flex flex-col justify-between gap-4 border-b pb-4 sm:flex-row sm:items-center"
        >
            <div>
                <h1 class="text-foreground text-2xl font-bold tracking-tight">
                    Hotels
                </h1>
                <p class="text-muted-foreground mt-0.5 text-sm">
                    Every hotel on the platform. Open a hotel to manage its
                    branches, plans and add-ons.
                </p>
            </div>
            <span
                class="bg-muted/70 text-muted-foreground border-border/60 inline-flex items-center self-start rounded-full border px-3 py-1 text-xs font-medium tabular-nums sm:self-auto"
            >
                {{ tenants.length }} total
            </span>
        </div>

        <MfaRequiredBanner
            action="Suspending, reactivating, cancelling, deleting tenants, or starting support access sessions"
        />

        <div class="grid gap-4 sm:grid-cols-3">
            <KpiCard
                title="Active Tenants"
                :value="activeCount"
                format="number"
                icon="🏨"
                subtitle="Production properties"
                class="delay-75"
            />
            <KpiCard
                title="Trialing"
                :value="trialingCount"
                format="number"
                icon="📈"
                subtitle="Active evaluation periods"
                class="delay-100"
            />
            <KpiCard
                title="Suspended"
                :value="suspendedCount"
                format="number"
                icon="📊"
                subtitle="Paused or restricted access"
                class="delay-150"
            />
        </div>

        <ChartCard
            title="Hotels"
            subtitle="One row per hotel. Branches live inside the hotel."
            class="delay-200"
        >
            <div
                v-if="tenants.length === 0"
                class="text-muted-foreground py-8 text-sm"
            >
                No tenants on the platform yet.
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
                                <th class="py-2.5 pr-4 font-medium">
                                    Branches
                                </th>
                                <th class="py-2.5 pr-4 font-medium">Plan</th>
                                <th class="py-2.5 text-right font-medium">
                                    Actions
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
                                    <Badge variant="outline">{{
                                        tenant.status
                                    }}</Badge>
                                    <div
                                        v-if="tenant.status_reason"
                                        class="text-muted-foreground mt-1 text-xs"
                                    >
                                        {{ tenant.status_reason }}
                                    </div>
                                </td>
                                <td class="text-muted-foreground py-3 pr-4">
                                    <Link
                                        :href="`/platform/tenants/${tenant.id}`"
                                        class="hover:text-primary underline-offset-4 hover:underline"
                                    >
                                        {{ tenant.branches_count }}
                                        {{
                                            tenant.branches_count === 1
                                                ? 'branch'
                                                : 'branches'
                                        }}
                                    </Link>
                                </td>
                                <td class="text-muted-foreground py-3 pr-4">
                                    {{ tenant.subscription?.plan_name ?? '—' }}
                                </td>
                                <td class="py-3 text-right">
                                    <div
                                        class="flex flex-wrap justify-end gap-2"
                                    >
                                        <Link
                                            :href="`/platform/tenants/${tenant.id}`"
                                            class="border-border/60 bg-card/95 hover:bg-muted/70 text-foreground inline-flex items-center rounded-lg border px-3 py-1.5 text-xs font-medium transition-colors"
                                        >
                                            Open
                                        </Link>
                                        <Button
                                            v-if="
                                                tenant.status === 'trialing' ||
                                                tenant.status === 'active'
                                            "
                                            size="sm"
                                            variant="destructive"
                                            :disabled="lifecycleForm.processing"
                                            @click="suspend(tenant)"
                                        >
                                            Suspend
                                        </Button>
                                        <Button
                                            v-if="tenant.status === 'suspended'"
                                            size="sm"
                                            :disabled="lifecycleForm.processing"
                                            @click="reactivate(tenant)"
                                        >
                                            Reactivate
                                        </Button>
                                        <Button
                                            v-if="
                                                tenant.status === 'active' ||
                                                tenant.status === 'trialing'
                                            "
                                            size="sm"
                                            variant="outline"
                                            :disabled="lifecycleForm.processing"
                                            @click="cancel(tenant)"
                                        >
                                            Cancel
                                        </Button>
                                        <Button
                                            v-if="
                                                tenant.status === 'active' ||
                                                tenant.status === 'trialing'
                                            "
                                            size="sm"
                                            variant="outline"
                                            :disabled="lifecycleForm.processing"
                                            @click="requestDeletion(tenant)"
                                        >
                                            Deletion request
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
                        v-for="tenant in tenants"
                        :key="tenant.id"
                        class="border-border/60 bg-muted/20 space-y-3 rounded-xl border p-3.5"
                    >
                        <div class="flex items-start justify-between gap-2">
                            <div>
                                <p
                                    class="text-foreground text-sm font-semibold"
                                >
                                    <Link
                                        :href="`/platform/tenants/${tenant.id}`"
                                        class="hover:text-primary underline-offset-4 hover:underline"
                                    >
                                        {{ tenant.name }}
                                    </Link>
                                </p>
                                <p class="text-muted-foreground text-xs">
                                    Plan:
                                    {{ tenant.subscription?.plan_name ?? '—' }}
                                    · {{ tenant.branches_count }}
                                    {{
                                        tenant.branches_count === 1
                                            ? 'branch'
                                            : 'branches'
                                    }}
                                </p>
                                <Link
                                    :href="`/platform/tenants/${tenant.id}`"
                                    class="text-primary mt-1 inline-block text-xs font-medium hover:underline"
                                >
                                    Manage branches
                                </Link>
                            </div>
                            <Badge variant="outline">{{ tenant.status }}</Badge>
                        </div>

                        <p
                            v-if="tenant.status_reason"
                            class="bg-muted/50 text-muted-foreground rounded-md px-2.5 py-1.5 text-xs"
                        >
                            {{ tenant.status_reason }}
                        </p>

                        <div class="flex flex-wrap gap-2">
                            <Button
                                v-if="
                                    tenant.status === 'trialing' ||
                                    tenant.status === 'active'
                                "
                                size="sm"
                                variant="destructive"
                                class="flex-1"
                                :disabled="lifecycleForm.processing"
                                @click="suspend(tenant)"
                            >
                                Suspend
                            </Button>
                            <Button
                                v-if="tenant.status === 'suspended'"
                                size="sm"
                                class="flex-1"
                                :disabled="lifecycleForm.processing"
                                @click="reactivate(tenant)"
                            >
                                Reactivate
                            </Button>
                            <Button
                                v-if="
                                    tenant.status === 'active' ||
                                    tenant.status === 'trialing'
                                "
                                size="sm"
                                variant="outline"
                                class="flex-1"
                                :disabled="lifecycleForm.processing"
                                @click="cancel(tenant)"
                            >
                                Cancel
                            </Button>
                            <Button
                                v-if="
                                    tenant.status === 'active' ||
                                    tenant.status === 'trialing'
                                "
                                size="sm"
                                variant="outline"
                                class="w-full"
                                :disabled="lifecycleForm.processing"
                                @click="requestDeletion(tenant)"
                            >
                                Deletion request
                            </Button>
                        </div>
                    </div>
                </div>
            </template>
        </ChartCard>
    </div>
</template>
