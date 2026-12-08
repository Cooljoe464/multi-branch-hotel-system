<script setup lang="ts">
import { Head, router, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import { Download, ShieldCheck } from '@lucide/vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import ChartCard from '@/components/analytics/ChartCard.vue';
import KpiCard from '@/components/analytics/KpiCard.vue';
import MfaRequiredBanner from '@/components/MfaRequiredBanner.vue';

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: '/dashboard' },
            { title: 'Platform', href: '#' },
            { title: 'Security', href: '#' },
        ],
    },
});

interface AuditEvent {
    id: number;
    area: string;
    action: string;
    actor_id: number | null;
    actor_email: string | null;
    tenant_id: number | null;
    tenant_name: string | null;
    subject_type: string | null;
    subject_id: number | null;
    reason: string | null;
    before: Record<string, unknown> | null;
    after: Record<string, unknown> | null;
    metadata: Record<string, unknown> | null;
    created_at: string | null;
}

const page = usePage();
const events = computed<AuditEvent[]>(
    () => (page.props.events ?? []) as AuditEvent[],
);
const filters = computed<Record<string, string>>(
    () => (page.props.filters ?? {}) as Record<string, string>,
);

const uniqueAreasCount = computed(
    () => new Set(events.value.map((e) => e.area)).size,
);

function exportAuditTrail(): void {
    router.get('/platform/security/audit/export', {
        tenant_id: filters.value.tenant_id ?? undefined,
        action: filters.value.action ?? undefined,
        area: filters.value.area ?? undefined,
    });
}
</script>

<template>
    <Head title="Platform Security" />

    <div class="flex h-full flex-1 flex-col gap-6 p-4 md:p-6">
        <div
            class="border-border/60 flex flex-col justify-between gap-4 border-b pb-4 sm:flex-row sm:items-center"
        >
            <div>
                <h1 class="text-foreground text-2xl font-bold tracking-tight">
                    Platform Security
                </h1>
                <p class="text-muted-foreground mt-0.5 text-sm">
                    Immutable audit trail of privileged platform actions.
                </p>
            </div>
            <Button
                size="sm"
                variant="outline"
                class="w-full sm:w-auto"
                @click="exportAuditTrail"
            >
                <Download class="mr-1.5 h-3.5 w-3.5" />
                Export CSV
            </Button>
        </div>

        <MfaRequiredBanner action="Exporting the security audit trail" />

        <div class="grid gap-4 sm:grid-cols-2">
            <KpiCard
                title="Audit Events"
                :value="events.length"
                format="number"
                icon="📊"
                subtitle="Recorded privileged actions"
                class="delay-75"
            />
            <KpiCard
                title="Covered Areas"
                :value="uniqueAreasCount"
                format="number"
                icon="📈"
                subtitle="Distinct control-plane domains"
                class="delay-150"
            />
        </div>

        <ChartCard
            title="Audit Events"
            subtitle="Chronological log of operator and governance actions"
            class="delay-200"
        >
            <div
                v-if="events.length === 0"
                class="text-muted-foreground flex items-center gap-2 py-8 text-sm"
            >
                <ShieldCheck class="h-4 w-4" />
                <span>No platform audit events recorded yet.</span>
            </div>

            <ul v-else class="divide-border/60 divide-y">
                <li
                    v-for="event in events"
                    :key="event.id"
                    class="flex flex-col gap-2 py-3.5 first:pt-1 last:pb-1"
                >
                    <div
                        class="flex flex-col justify-between gap-1.5 sm:flex-row sm:items-center"
                    >
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="text-foreground text-sm font-semibold">
                                {{ event.action }}
                            </span>
                            <Badge variant="outline" class="text-xs">
                                {{ event.area }}
                            </Badge>
                        </div>
                        <span
                            class="text-muted-foreground text-xs tabular-nums"
                        >
                            {{ event.created_at }}
                        </span>
                    </div>
                    <div
                        class="text-muted-foreground flex flex-wrap items-center gap-x-3 gap-y-1 text-xs"
                    >
                        <span>
                            Actor:
                            <span class="text-foreground font-medium">{{
                                event.actor_email ?? 'unknown'
                            }}</span>
                        </span>
                        <span>
                            Tenant:
                            <span class="text-foreground font-medium">{{
                                event.tenant_name ?? 'platform'
                            }}</span>
                        </span>
                        <span v-if="event.reason">
                            Reason: {{ event.reason }}
                        </span>
                    </div>
                </li>
            </ul>
        </ChartCard>
    </div>
</template>
