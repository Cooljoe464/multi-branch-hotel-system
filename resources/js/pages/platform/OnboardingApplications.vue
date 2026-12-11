<script setup lang="ts">
import { Head, useForm, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import { toast } from 'vue-sonner';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import ChartCard from '@/components/analytics/ChartCard.vue';
import MfaRequiredBanner from '@/components/MfaRequiredBanner.vue';

interface OnboardingDecision {
    status: string;
    note: string | null;
    decided_at: string | null;
}

interface OnboardingApplicationRow {
    id: number;
    email: string;
    status: string;
    submitted_at: string | null;
    decided_at: string | null;
    decision_note: string | null;
    ip_address: string | null;
    user_agent: string | null;
    details: Record<string, unknown> | null;
    documents: Array<{ key: string; size: number }> | null;
    approval: {
        id: number;
        status: string;
        action: string;
        decision: OnboardingDecision | null;
    } | null;
}

const page = usePage();
const applications = computed<OnboardingApplicationRow[]>(
    () => (page.props.applications ?? []) as OnboardingApplicationRow[],
);

const approveForm = useForm();
const rejectForm = useForm();

function approve(application: OnboardingApplicationRow): void {
    const mode = window.prompt('Decision mode (trial or payment)');

    if (mode !== 'trial' && mode !== 'payment') {
        return;
    }

    const trialDays =
        mode === 'trial'
            ? window.prompt('Trial days (7, 14, 30, 90 or 180)')
            : '0';

    if (mode === 'trial' && (trialDays === null || Number(trialDays) < 7)) {
        toast.error('Trial days must be at least 7.');

        return;
    }

    const payload = {
        mode,
        ...(mode === 'trial' ? { trial_days: Number(trialDays) } : {}),
    };

    approveForm
        .transform(() => payload)
        .post(
            `/platform/onboarding/approvals/${application.approval?.id}/approve`,
        );
}

function reject(application: OnboardingApplicationRow): void {
    const reason = window.prompt(
        'Rejection reason (shared with the applicant)',
    );

    if (reason === null || reason.trim() === '') {
        return;
    }

    rejectForm
        .transform(() => ({ reason }))
        .post(
            `/platform/onboarding/approvals/${application.approval?.id}/reject`,
        );
}
</script>

<template>
    <Head title="Onboarding Applications" />

    <div class="flex h-full flex-1 flex-col gap-6 p-4 md:p-6">
        <header
            class="border-border/60 flex flex-col justify-between gap-4 border-b pb-4 sm:flex-row sm:items-center"
        >
            <div>
                <h1 class="text-foreground text-2xl font-bold tracking-tight">
                    Onboarding Applications
                </h1>
                <p class="text-muted-foreground mt-0.5 text-sm">
                    Self-serve applications awaiting property provisioning.
                </p>
            </div>
            <span
                class="bg-muted/70 text-muted-foreground border-border/60 inline-flex items-center self-start rounded-full border px-3 py-1 text-xs font-medium tabular-nums sm:self-auto"
            >
                {{ applications.length }} application(s)
            </span>
        </header>

        <MfaRequiredBanner
            action="Approving or rejecting onboarding applications"
        />

        <ChartCard
            title="Applications Queue"
            subtitle="Review applicant details and approve or reject provisioning"
            class="delay-75"
        >
            <div
                v-if="applications.length === 0"
                class="text-muted-foreground py-8 text-sm"
            >
                No onboarding applications are awaiting a decision.
            </div>

            <template v-else>
                <!-- Desktop Table -->
                <div class="hidden overflow-x-auto md:block">
                    <table class="w-full text-left text-sm">
                        <thead
                            class="text-muted-foreground border-b text-xs uppercase"
                        >
                            <tr>
                                <th class="py-2.5 pr-4 font-medium">
                                    Applicant
                                </th>
                                <th class="py-2.5 pr-4 font-medium">
                                    Submitted
                                </th>
                                <th class="py-2.5 pr-4 font-medium">Status</th>
                                <th class="py-2.5 pr-4 font-medium">
                                    Decision
                                </th>
                                <th class="py-2.5 text-right font-medium">
                                    Actions
                                </th>
                            </tr>
                        </thead>
                        <tbody class="divide-border/60 divide-y">
                            <tr
                                v-for="application in applications"
                                :key="application.id"
                            >
                                <td class="py-3 pr-4">
                                    <div class="font-medium">
                                        {{ application.email }}
                                    </div>
                                    <div
                                        v-if="application.ip_address"
                                        class="text-muted-foreground text-xs tabular-nums"
                                    >
                                        {{ application.ip_address }}
                                    </div>
                                </td>
                                <td
                                    class="text-muted-foreground py-3 pr-4 text-xs tabular-nums"
                                >
                                    {{
                                        application.submitted_at
                                            ? new Date(
                                                  application.submitted_at,
                                              ).toLocaleString()
                                            : '—'
                                    }}
                                </td>
                                <td class="py-3 pr-4">
                                    <Badge variant="outline">{{
                                        application.status
                                    }}</Badge>
                                </td>
                                <td class="py-3 pr-4">
                                    <span v-if="application.approval?.decision">
                                        {{
                                            application.approval.decision.status
                                        }}
                                        <span
                                            v-if="
                                                application.approval.decision
                                                    .note
                                            "
                                            class="text-muted-foreground text-xs"
                                        >
                                            —
                                            {{
                                                application.approval.decision
                                                    .note
                                            }}
                                        </span>
                                    </span>
                                    <span v-else class="text-muted-foreground"
                                        >Pending</span
                                    >
                                </td>
                                <td class="py-3 text-right">
                                    <div class="flex justify-end gap-2">
                                        <Button
                                            size="sm"
                                            :disabled="
                                                application.approval === null ||
                                                approveForm.processing
                                            "
                                            @click="approve(application)"
                                        >
                                            Approve
                                        </Button>
                                        <Button
                                            size="sm"
                                            variant="destructive"
                                            :disabled="
                                                application.approval === null ||
                                                rejectForm.processing
                                            "
                                            @click="reject(application)"
                                        >
                                            Reject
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
                        v-for="application in applications"
                        :key="application.id"
                        class="border-border/60 bg-muted/20 space-y-3 rounded-xl border p-3.5"
                    >
                        <div class="flex items-start justify-between gap-2">
                            <div class="min-w-0">
                                <p
                                    class="text-foreground truncate text-sm font-semibold"
                                >
                                    {{ application.email }}
                                </p>
                                <p
                                    v-if="application.ip_address"
                                    class="text-muted-foreground text-xs tabular-nums"
                                >
                                    {{ application.ip_address }}
                                </p>
                            </div>
                            <Badge variant="outline">{{
                                application.status
                            }}</Badge>
                        </div>

                        <div class="grid grid-cols-2 gap-2 text-xs">
                            <div>
                                <p class="text-muted-foreground">Submitted</p>
                                <p
                                    class="text-foreground font-medium tabular-nums"
                                >
                                    {{
                                        application.submitted_at
                                            ? new Date(
                                                  application.submitted_at,
                                              ).toLocaleDateString()
                                            : '—'
                                    }}
                                </p>
                            </div>
                            <div>
                                <p class="text-muted-foreground">Decision</p>
                                <p class="text-foreground font-medium">
                                    {{
                                        application.approval?.decision
                                            ?.status ?? 'Pending'
                                    }}
                                </p>
                            </div>
                        </div>

                        <p
                            v-if="application.approval?.decision?.note"
                            class="bg-muted/50 text-muted-foreground rounded-md px-2.5 py-1.5 text-xs"
                        >
                            {{ application.approval.decision.note }}
                        </p>

                        <div class="grid grid-cols-2 gap-2">
                            <Button
                                size="sm"
                                :disabled="
                                    application.approval === null ||
                                    approveForm.processing
                                "
                                @click="approve(application)"
                            >
                                Approve
                            </Button>
                            <Button
                                size="sm"
                                variant="destructive"
                                :disabled="
                                    application.approval === null ||
                                    rejectForm.processing
                                "
                                @click="reject(application)"
                            >
                                Reject
                            </Button>
                        </div>
                    </div>
                </div>
            </template>
        </ChartCard>
    </div>
</template>
