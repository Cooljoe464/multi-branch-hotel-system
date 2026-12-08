<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import {
    Activity,
    AlertTriangle,
    ArrowUpRight,
    CheckCircle2,
    FileBarChart2,
    LayoutDashboard,
} from '@lucide/vue';
import ChartCard from '@/components/analytics/ChartCard.vue';
import KpiCard from '@/components/analytics/KpiCard.vue';

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: '/dashboard' },
            { title: 'Platform', href: '#' },
            { title: 'Health', href: '#' },
        ],
    },
});

const page = usePage();
const failedJobs = computed<number>(
    () => (page.props.failedJobs ?? 0) as number,
);
const queueDepth = computed<number>(
    () => (page.props.queueDepth ?? 0) as number,
);
const isHealthy = computed(() => failedJobs.value === 0);
</script>

<template>
    <Head title="Platform Health" />

    <div class="flex h-full flex-1 flex-col gap-6 p-4 md:p-6">
        <div
            class="border-border/60 flex flex-col justify-between gap-4 border-b pb-4 sm:flex-row sm:items-center"
        >
            <div class="space-y-1">
                <div class="flex flex-wrap items-center gap-3">
                    <h1
                        class="text-foreground text-2xl font-bold tracking-tight"
                    >
                        Platform Health
                    </h1>
                    <span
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
                        />
                        <span>{{
                            isHealthy ? 'Systems Healthy' : 'Attention Needed'
                        }}</span>
                    </span>
                </div>
                <p class="text-muted-foreground text-sm">
                    Failed jobs, queue depth and operator tooling.
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <Link
                    href="/platform"
                    class="border-border/60 bg-card/95 hover:bg-muted/70 text-foreground inline-flex items-center gap-1.5 rounded-lg border px-3 py-1.5 text-xs font-medium transition-colors"
                >
                    <LayoutDashboard class="h-3.5 w-3.5" />
                    <span>Platform Console</span>
                </Link>
                <Link
                    href="/platform/reports"
                    class="border-border/60 bg-card/95 hover:bg-muted/70 text-foreground inline-flex items-center gap-1.5 rounded-lg border px-3 py-1.5 text-xs font-medium transition-colors"
                >
                    <FileBarChart2 class="h-3.5 w-3.5" />
                    <span>Platform Reports</span>
                </Link>
            </div>
        </div>

        <div class="grid gap-4 sm:grid-cols-2">
            <KpiCard
                title="Failed Jobs (7d)"
                :value="failedJobs"
                format="number"
                icon="📈"
                :subtitle="
                    isHealthy
                        ? 'Zero failures in the last 7 days'
                        : 'Failed jobs require inspection'
                "
                class="delay-75"
            />
            <KpiCard
                title="Queue Depth"
                :value="queueDepth"
                format="number"
                icon="📊"
                subtitle="Pending background jobs"
                class="delay-150"
            />
        </div>

        <ChartCard
            title="Background Jobs &amp; Runtime Status"
            subtitle="Live worker queue posture across the control plane"
            class="delay-200"
        >
            <div class="grid gap-3 pt-1 md:grid-cols-2">
                <div
                    class="border-border/50 bg-muted/30 flex items-center gap-3.5 rounded-xl border p-4"
                >
                    <div
                        :class="
                            isHealthy
                                ? 'border-emerald-500/20 bg-emerald-500/10 text-emerald-600 dark:text-emerald-400'
                                : 'border-rose-500/20 bg-rose-500/10 text-rose-600 dark:text-rose-400'
                        "
                        class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg border"
                    >
                        <CheckCircle2 v-if="isHealthy" class="h-5 w-5" />
                        <AlertTriangle v-else class="h-5 w-5" />
                    </div>
                    <div>
                        <p class="text-foreground text-sm font-semibold">
                            Failed jobs (7 days):
                            <span class="tabular-nums">{{ failedJobs }}</span>
                        </p>
                        <p class="text-muted-foreground text-xs">
                            {{
                                isHealthy
                                    ? 'All scheduled and async jobs are completing cleanly.'
                                    : 'Review failed job payloads and retry queue workers.'
                            }}
                        </p>
                    </div>
                </div>

                <div
                    class="border-border/50 bg-muted/30 flex items-center justify-between gap-3.5 rounded-xl border p-4"
                >
                    <div class="flex items-center gap-3.5">
                        <div
                            class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg border border-indigo-500/20 bg-indigo-500/10 text-indigo-600 dark:text-indigo-400"
                        >
                            <Activity class="h-5 w-5" />
                        </div>
                        <div>
                            <p class="text-foreground text-sm font-semibold">
                                Queue depth:
                                <span class="tabular-nums">{{
                                    queueDepth
                                }}</span>
                            </p>
                            <p class="text-muted-foreground text-xs">
                                Current jobs waiting in active Horizon queues.
                            </p>
                        </div>
                    </div>
                    <Link
                        href="/platform"
                        class="text-muted-foreground hover:text-foreground inline-flex items-center gap-1 text-xs font-medium"
                    >
                        <span class="hidden sm:inline">Console</span>
                        <ArrowUpRight class="h-4 w-4" />
                    </Link>
                </div>
            </div>
        </ChartCard>
    </div>
</template>
