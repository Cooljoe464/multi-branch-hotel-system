<script setup lang="ts">
import { computed, defineAsyncComponent } from 'vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import {
    Activity,
    AlertTriangle,
    ArrowUpRight,
    Building2,
    CheckCircle2,
    Headphones,
    Layers,
    ShieldCheck,
} from '@lucide/vue';
import ChartCard from '@/components/analytics/ChartCard.vue';
import KpiCard from '@/components/analytics/KpiCard.vue';

const PlatformTenantDonut = defineAsyncComponent(
    () => import('@/components/analytics/PlatformTenantDonut.vue'),
);

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: '/dashboard' },
            { title: 'Platform', href: '#' },
        ],
    },
});

const page = usePage();
const tenantCounts = computed<Record<string, number>>(
    () => (page.props.tenantCounts ?? {}) as Record<string, number>,
);
const failedJobs = computed<number>(
    () => (page.props.failedJobs ?? 0) as number,
);
const queueDepth = computed<number>(
    () => (page.props.queueDepth ?? 0) as number,
);
const pendingApprovals = computed<number>(
    () => (page.props.pendingApprovals ?? 0) as number,
);
const supportSessions = computed<number>(
    () => (page.props.supportSessions ?? 0) as number,
);

const totalTenants = computed(() =>
    Object.values(tenantCounts.value).reduce(
        (sum, count) => sum + (Number(count) || 0),
        0,
    ),
);

const activeTenants = computed(() => Number(tenantCounts.value.active ?? 0));
const isHealthy = computed(() => failedJobs.value === 0);
</script>

<template>
    <Head title="Platform Dashboard" />

    <div class="flex h-full flex-1 flex-col gap-6 p-4 md:p-6">
        <!-- Header -->
        <div
            class="border-border/60 flex flex-col justify-between gap-4 border-b pb-4 sm:flex-row sm:items-center"
        >
            <div class="space-y-1">
                <div class="flex flex-wrap items-center gap-3">
                    <h1
                        class="text-foreground text-2xl font-bold tracking-tight"
                    >
                        Platform Dashboard
                    </h1>
                    <div
                        :class="
                            isHealthy
                                ? 'border-emerald-500/20 bg-emerald-500/10 text-emerald-600 dark:text-emerald-400'
                                : 'border-rose-500/20 bg-rose-500/10 text-rose-600 dark:text-rose-400'
                        "
                        class="inline-flex items-center gap-1.5 rounded-full border px-2.5 py-0.5 text-xs font-medium"
                    >
                        <span
                            :class="
                                isHealthy
                                    ? 'animate-pulse bg-emerald-500'
                                    : 'animate-pulse bg-rose-500'
                            "
                            class="size-1.5 rounded-full"
                        ></span>
                        <span>{{
                            isHealthy ? 'Systems Healthy' : 'Attention Needed'
                        }}</span>
                    </div>
                </div>
                <p class="text-muted-foreground text-sm">
                    Tenant lifecycle and platform health across every tenant.
                </p>
            </div>

            <div class="flex items-center gap-2">
                <Link
                    href="/platform/tenants"
                    class="border-border/60 bg-card/95 hover:bg-muted/70 text-foreground inline-flex items-center gap-1.5 rounded-lg border px-3 py-1.5 text-xs font-medium transition-colors"
                >
                    <Building2 class="h-3.5 w-3.5" />
                    <span>Manage Tenants</span>
                </Link>
                <Link
                    href="/platform/health"
                    class="border-border/60 bg-card/95 hover:bg-muted/70 text-foreground inline-flex items-center gap-1.5 rounded-lg border px-3 py-1.5 text-xs font-medium transition-colors"
                >
                    <Activity class="h-3.5 w-3.5" />
                    <span>System Health</span>
                </Link>
            </div>
        </div>

        <!-- Band 1: Core Platform KPIs -->
        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <KpiCard
                title="Total Tenants"
                :value="totalTenants"
                format="number"
                icon="🏨"
                :subtitle="`${activeTenants} active on platform`"
                class="delay-75"
            />
            <KpiCard
                title="Queue Depth"
                :value="queueDepth"
                format="number"
                icon="📊"
                subtitle="Pending background jobs"
                class="delay-100"
            />
            <KpiCard
                title="Failed Jobs (7d)"
                :value="failedJobs"
                format="number"
                icon="📈"
                :subtitle="
                    failedJobs === 0
                        ? 'Zero failures in last 7 days'
                        : 'Check Horizon / health console'
                "
                class="delay-150"
            />
            <KpiCard
                title="Pending Approvals"
                :value="pendingApprovals"
                format="number"
                icon="💰"
                subtitle="Awaiting second approver"
                class="delay-200"
            />
        </div>

        <!-- Band 2: Tenant Distribution + Operations & Health -->
        <div class="grid items-stretch gap-6 lg:grid-cols-12">
            <div class="lg:col-span-5">
                <PlatformTenantDonut
                    :tenant-counts="tenantCounts"
                    :height="205"
                    class="h-full delay-200"
                />
            </div>

            <div class="lg:col-span-7">
                <ChartCard
                    title="Platform Operations & Health"
                    subtitle="Control-plane queues, governance, and active support"
                    class="h-full delay-300"
                >
                    <div class="grid gap-3 pt-1">
                        <!-- Queue & Failed Jobs -->
                        <Link
                            href="/platform/health"
                            class="border-border/50 bg-muted/30 hover:bg-muted/60 group flex items-center justify-between rounded-xl border p-4 transition-all"
                        >
                            <div class="flex items-center gap-3.5">
                                <div
                                    :class="
                                        isHealthy
                                            ? 'border-emerald-500/20 bg-emerald-500/10 text-emerald-600 dark:text-emerald-400'
                                            : 'border-rose-500/20 bg-rose-500/10 text-rose-600 dark:text-rose-400'
                                    "
                                    class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg border"
                                >
                                    <CheckCircle2
                                        v-if="isHealthy"
                                        class="h-5 w-5"
                                    />
                                    <AlertTriangle v-else class="h-5 w-5" />
                                </div>
                                <div>
                                    <p
                                        class="text-foreground text-sm font-semibold"
                                    >
                                        Platform Health &amp; Queues
                                    </p>
                                    <p class="text-muted-foreground text-xs">
                                        Failed jobs (7d):
                                        <span
                                            class="text-foreground font-medium tabular-nums"
                                            >{{ failedJobs }}</span
                                        >
                                        · Queue depth:
                                        <span
                                            class="text-foreground font-medium tabular-nums"
                                            >{{ queueDepth }}</span
                                        >
                                    </p>
                                </div>
                            </div>
                            <ArrowUpRight
                                class="text-muted-foreground group-hover:text-foreground h-4 w-4 transition-transform group-hover:translate-x-0.5 group-hover:-translate-y-0.5"
                            />
                        </Link>

                        <!-- Pending Approvals -->
                        <Link
                            href="/platform/onboarding/applications"
                            class="border-border/50 bg-muted/30 hover:bg-muted/60 group flex items-center justify-between rounded-xl border p-4 transition-all"
                        >
                            <div class="flex items-center gap-3.5">
                                <div
                                    class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg border border-amber-500/20 bg-amber-500/10 text-amber-600 dark:text-amber-400"
                                >
                                    <ShieldCheck class="h-5 w-5" />
                                </div>
                                <div>
                                    <p
                                        class="text-foreground text-sm font-semibold"
                                    >
                                        Pending Approvals
                                    </p>
                                    <p class="text-muted-foreground text-xs">
                                        <span
                                            class="text-foreground font-medium tabular-nums"
                                            >{{ pendingApprovals }}</span
                                        >
                                        request(s) awaiting a second approver
                                    </p>
                                </div>
                            </div>
                            <ArrowUpRight
                                class="text-muted-foreground group-hover:text-foreground h-4 w-4 transition-transform group-hover:translate-x-0.5 group-hover:-translate-y-0.5"
                            />
                        </Link>

                        <!-- Support Access -->
                        <div
                            class="border-border/50 bg-muted/30 flex items-center justify-between rounded-xl border p-4"
                        >
                            <div class="flex items-center gap-3.5">
                                <div
                                    class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg border border-indigo-500/20 bg-indigo-500/10 text-indigo-600 dark:text-indigo-400"
                                >
                                    <Headphones class="h-5 w-5" />
                                </div>
                                <div>
                                    <p
                                        class="text-foreground text-sm font-semibold"
                                    >
                                        Support Access
                                    </p>
                                    <p class="text-muted-foreground text-xs">
                                        <span
                                            class="text-foreground font-medium tabular-nums"
                                            >{{ supportSessions }}</span
                                        >
                                        active support session(s)
                                    </p>
                                </div>
                            </div>
                            <span
                                :class="
                                    supportSessions > 0
                                        ? 'border-indigo-500/20 bg-indigo-500/10 text-indigo-600 dark:text-indigo-400'
                                        : 'border-border/60 bg-muted text-muted-foreground'
                                "
                                class="rounded-full border px-2.5 py-0.5 text-xs font-medium tabular-nums"
                            >
                                {{ supportSessions > 0 ? 'Active' : 'Idle' }}
                            </span>
                        </div>

                        <!-- Tenant Directory -->
                        <Link
                            href="/platform/tenants"
                            class="border-border/50 bg-muted/30 hover:bg-muted/60 group flex items-center justify-between rounded-xl border p-4 transition-all"
                        >
                            <div class="flex items-center gap-3.5">
                                <div
                                    class="bg-muted/70 border-border/60 text-muted-foreground flex h-10 w-10 shrink-0 items-center justify-center rounded-lg border"
                                >
                                    <Layers class="h-5 w-5" />
                                </div>
                                <div>
                                    <p
                                        class="text-foreground text-sm font-semibold"
                                    >
                                        Tenant Directory &amp; Lifecycle
                                    </p>
                                    <p class="text-muted-foreground text-xs">
                                        Manage plans, suspensions, and tenant
                                        provisioning
                                    </p>
                                </div>
                            </div>
                            <ArrowUpRight
                                class="text-muted-foreground group-hover:text-foreground h-4 w-4 transition-transform group-hover:translate-x-0.5 group-hover:-translate-y-0.5"
                            />
                        </Link>
                    </div>
                </ChartCard>
            </div>
        </div>
    </div>
</template>
