<script setup lang="ts">
import { Head, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import { Badge } from '@/components/ui/badge';
import ChartCard from '@/components/analytics/ChartCard.vue';
import KpiCard from '@/components/analytics/KpiCard.vue';

interface EdgeAgentRow {
    id: number;
    name: string;
    agent_id: string;
    status: string;
    protocol_version: string;
    last_seen_at: string | null;
    is_stale: boolean;
    tenant_id: number | null;
    tenant_name: string | null;
    branch_id: number | null;
    branch_name: string | null;
}

const page = usePage();
const agents = computed<EdgeAgentRow[]>(
    () => (page.props.agents ?? []) as EdgeAgentRow[],
);
const currentVersion = computed<string>(
    () => (page.props.current_version as string) ?? 'unknown',
);
const staleCount = computed(
    () => agents.value.filter((agent) => agent.is_stale).length,
);
</script>

<template>
    <Head title="Integrations" />

    <div class="flex h-full flex-1 flex-col gap-6 p-4 md:p-6">
        <div
            class="border-border/60 flex flex-col justify-between gap-4 border-b pb-4 sm:flex-row sm:items-center"
        >
            <div>
                <h1 class="text-foreground text-2xl font-bold tracking-tight">
                    Integrations
                </h1>
                <p class="text-muted-foreground mt-0.5 text-sm">
                    Edge agent fleet across every tenant.
                </p>
            </div>
            <span
                class="bg-muted/70 text-muted-foreground border-border/60 inline-flex items-center self-start rounded-full border px-3 py-1 text-xs font-medium sm:self-auto"
            >
                Protocol v{{ currentVersion }}
            </span>
        </div>

        <div class="grid gap-4 sm:grid-cols-2">
            <KpiCard
                title="Registered Agents"
                :value="agents.length"
                format="number"
                icon="🏨"
                subtitle="Edge connectors across properties"
                class="delay-75"
            />
            <KpiCard
                title="Stale Agents"
                :value="staleCount"
                format="number"
                icon="📈"
                :subtitle="
                    staleCount === 0
                        ? 'All agents reporting normally'
                        : 'Agents needing heartbeat check'
                "
                class="delay-150"
            />
        </div>

        <ChartCard
            title="Edge Agents"
            subtitle="Live protocol and heartbeat status by property"
            class="delay-200"
        >
            <div
                v-if="agents.length === 0"
                class="text-muted-foreground py-8 text-sm"
            >
                No edge agents registered yet.
            </div>

            <template v-else>
                <!-- Desktop Table -->
                <div class="hidden overflow-x-auto md:block">
                    <table class="w-full text-left text-sm">
                        <thead
                            class="text-muted-foreground border-b text-xs uppercase"
                        >
                            <tr>
                                <th class="py-2.5 pr-4 font-medium">Agent</th>
                                <th class="py-2.5 pr-4 font-medium">Tenant</th>
                                <th class="py-2.5 pr-4 font-medium">Branch</th>
                                <th class="py-2.5 pr-4 font-medium">Status</th>
                                <th class="py-2.5 font-medium">Last seen</th>
                            </tr>
                        </thead>
                        <tbody class="divide-border/60 divide-y">
                            <tr v-for="agent in agents" :key="agent.id">
                                <td class="py-3 pr-4 font-medium">
                                    {{ agent.name }}
                                </td>
                                <td class="text-muted-foreground py-3 pr-4">
                                    {{ agent.tenant_name ?? '—' }}
                                </td>
                                <td class="text-muted-foreground py-3 pr-4">
                                    {{ agent.branch_name ?? '—' }}
                                </td>
                                <td class="py-3 pr-4">
                                    <div class="flex items-center gap-2">
                                        <Badge variant="outline">{{
                                            agent.status
                                        }}</Badge>
                                        <Badge
                                            v-if="agent.is_stale"
                                            variant="secondary"
                                            class="text-xs"
                                        >
                                            Stale
                                        </Badge>
                                    </div>
                                </td>
                                <td
                                    class="text-muted-foreground py-3 text-xs tabular-nums"
                                >
                                    {{ agent.last_seen_at ?? 'never' }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Mobile Cards -->
                <div class="grid gap-3 md:hidden">
                    <div
                        v-for="agent in agents"
                        :key="agent.id"
                        class="border-border/60 bg-muted/20 space-y-2.5 rounded-xl border p-3.5"
                    >
                        <div class="flex items-start justify-between gap-2">
                            <p class="text-foreground text-sm font-semibold">
                                {{ agent.name }}
                            </p>
                            <div class="flex items-center gap-1.5">
                                <Badge variant="outline">{{
                                    agent.status
                                }}</Badge>
                                <Badge
                                    v-if="agent.is_stale"
                                    variant="secondary"
                                    class="text-xs"
                                >
                                    Stale
                                </Badge>
                            </div>
                        </div>
                        <div class="grid grid-cols-2 gap-2 text-xs">
                            <div>
                                <p class="text-muted-foreground">Tenant</p>
                                <p class="text-foreground font-medium">
                                    {{ agent.tenant_name ?? '—' }}
                                </p>
                            </div>
                            <div>
                                <p class="text-muted-foreground">Branch</p>
                                <p class="text-foreground font-medium">
                                    {{ agent.branch_name ?? '—' }}
                                </p>
                            </div>
                        </div>
                        <p class="text-muted-foreground text-xs tabular-nums">
                            Last seen: {{ agent.last_seen_at ?? 'never' }}
                        </p>
                    </div>
                </div>
            </template>
        </ChartCard>
    </div>
</template>
