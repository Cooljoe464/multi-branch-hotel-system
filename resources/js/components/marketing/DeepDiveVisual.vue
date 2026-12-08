<script setup lang="ts">
import {
    CheckCircle2,
    CloudOff,
    FileText,
    MessageCircle,
    RefreshCw,
    ShieldCheck,
} from '@lucide/vue';

defineProps<{ variant: string }>();

const branches = [
    {
        name: 'Demo Lagos Hotel',
        city: 'Lagos',
        occupancy: '84%',
        adr: '₦92,500',
        width: '84%',
    },
    {
        name: 'Demo Abuja Suites',
        city: 'Abuja',
        occupancy: '71%',
        adr: '₦78,000',
        width: '71%',
    },
    {
        name: 'Marina Residences',
        city: 'Lagos',
        occupancy: '92%',
        adr: '₦105,000',
        width: '92%',
    },
    {
        name: 'Calabar Beach Resort',
        city: 'Calabar',
        occupancy: '66%',
        adr: '₦61,000',
        width: '66%',
    },
];

const syncItems = [
    { label: 'Front desk writes', value: '3 queued', tone: 'text-brass' },
    { label: 'Last sync', value: '18s ago', tone: 'text-palm' },
    { label: 'Conflict review', value: '1 item', tone: 'text-destructive' },
    { label: 'Local database', value: 'Healthy', tone: 'text-palm' },
];

const journal = [
    { account: '1200 · Guest ledger', debit: '₦184,500', credit: '—' },
    { account: '4100 · Room revenue', debit: '—', credit: '₦184,500' },
    { account: '2200 · VAT payable', debit: '—', credit: '₦13,838' },
];

const journey = [
    {
        icon: CheckCircle2,
        label: 'Pre-arrival check-in',
        detail: 'Guest completes details before travel',
    },
    {
        icon: MessageCircle,
        label: 'WhatsApp concierge',
        detail: 'Answers from this property only',
    },
    {
        icon: CloudOff,
        label: 'Wi-Fi and mobile key',
        detail: 'Access tied to the active stay',
    },
    {
        icon: FileText,
        label: 'Folio and survey',
        detail: 'Bill, payment and feedback in one record',
    },
];
</script>

<template>
    <div
        class="border-line bg-surface rounded-2xl border p-5 shadow-[0_30px_70px_-50px_rgba(15,26,23,0.5)]"
    >
        <template v-if="variant === 'portfolio'">
            <div class="grid gap-3 sm:grid-cols-2">
                <div
                    v-for="branch in branches"
                    :key="branch.name"
                    class="border-line rounded-lg border p-3"
                >
                    <p class="text-ink text-xs font-semibold">
                        {{ branch.name }}
                    </p>
                    <p class="text-ink-soft text-[10px]">{{ branch.city }}</p>
                    <div class="mt-3 flex items-end justify-between">
                        <div>
                            <p class="text-ink-soft text-[9px]">Occupancy</p>
                            <p
                                class="font-display text-ink text-xl leading-none"
                            >
                                {{ branch.occupancy }}
                            </p>
                        </div>
                        <div class="text-right">
                            <p class="text-ink-soft text-[9px]">ADR</p>
                            <p class="text-ink text-sm font-semibold">
                                {{ branch.adr }}
                            </p>
                        </div>
                    </div>
                    <div
                        class="bg-line mt-2 h-1.5 overflow-hidden rounded-full"
                    >
                        <div
                            class="bg-palm h-1.5 rounded-full"
                            :style="{ width: branch.width }"
                        />
                    </div>
                </div>
            </div>
            <div
                class="bg-ink text-canvas mt-3 flex items-center justify-between rounded-lg px-4 py-3"
            >
                <p class="text-[10px] tracking-wide uppercase opacity-70">
                    Group ledger
                </p>
                <p class="font-display text-lg">₦148.2m</p>
            </div>
        </template>

        <template v-else-if="variant === 'offline'">
            <div class="flex items-center justify-between">
                <p class="text-ink text-xs font-semibold">Sync health</p>
                <span
                    class="bg-palm/10 text-palm flex items-center gap-1 rounded-full px-2 py-1 text-[10px]"
                >
                    <RefreshCw class="size-3" /> Live
                </span>
            </div>
            <div class="mt-4 space-y-2">
                <div
                    v-for="item in syncItems"
                    :key="item.label"
                    class="border-line flex items-center justify-between rounded-lg border px-3 py-2.5"
                >
                    <p class="text-ink-soft text-[11px]">{{ item.label }}</p>
                    <p class="text-[11px] font-semibold" :class="item.tone">
                        {{ item.value }}
                    </p>
                </div>
            </div>
            <div class="bg-brass-soft mt-4 rounded-lg p-3">
                <p class="text-ink text-[10px] font-medium">
                    Offline mode ready
                </p>
                <p class="text-ink-soft mt-1 text-[10px] leading-relaxed">
                    Check-in, housekeeping and folio writes continue locally and
                    replay when the connection returns.
                </p>
            </div>
        </template>

        <template v-else-if="variant === 'compliance'">
            <div class="flex items-center justify-between">
                <p class="text-ink text-xs font-semibold">Journal entry</p>
                <span
                    class="bg-palm/10 text-palm flex items-center gap-1 rounded-full px-2 py-1 text-[10px]"
                >
                    <ShieldCheck class="size-3" /> Posted
                </span>
            </div>
            <div class="border-line mt-4 overflow-hidden rounded-lg border">
                <div
                    class="border-line bg-brass-soft/60 text-ink grid grid-cols-[1fr_auto_auto] gap-2 border-b px-3 py-2 text-[9px] font-semibold tracking-wider uppercase"
                >
                    <span>Account</span><span>Debit</span><span>Credit</span>
                </div>
                <div
                    v-for="row in journal"
                    :key="row.account"
                    class="border-line grid grid-cols-[1fr_auto_auto] gap-2 border-b px-3 py-2 text-[10px] last:border-0"
                >
                    <span class="text-ink-soft">{{ row.account }}</span>
                    <span class="text-ink text-right">{{ row.debit }}</span>
                    <span class="text-ink text-right">{{ row.credit }}</span>
                </div>
            </div>
            <p class="text-ink-soft mt-3 text-[10px]">
                Append-only · approved by night audit · 25 Nov 2026
            </p>
        </template>

        <template v-else>
            <div class="space-y-3">
                <div
                    v-for="step in journey"
                    :key="step.label"
                    class="border-line flex items-start gap-3 rounded-lg border p-3"
                >
                    <span
                        class="bg-brass-soft text-brass flex size-8 shrink-0 items-center justify-center rounded-full"
                    >
                        <component :is="step.icon" class="size-4" />
                    </span>
                    <div>
                        <p class="text-ink text-[11px] font-semibold">
                            {{ step.label }}
                        </p>
                        <p class="text-ink-soft mt-0.5 text-[10px]">
                            {{ step.detail }}
                        </p>
                    </div>
                </div>
            </div>
        </template>
    </div>
</template>
