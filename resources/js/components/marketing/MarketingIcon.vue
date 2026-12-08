<script setup lang="ts">
import type { Component } from 'vue';
import { computed } from 'vue';
import {
    BarChart3,
    BedDouble,
    Building2,
    CalendarCheck,
    ChartNoAxesCombined,
    CheckCircle2,
    CloudOff,
    Database,
    FileCheck2,
    Globe2,
    HeartHandshake,
    KeyRound,
    Layers,
    LockKeyhole,
    Mail,
    MapPin,
    MessageCircle,
    Phone,
    ReceiptText,
    Server,
    ShieldCheck,
    Sparkles,
    UtensilsCrossed,
    Wallet,
    Wifi,
} from '@lucide/vue';

const props = defineProps<{
    name: string;
    class?: string;
}>();

const icons: Record<string, Component> = {
    'front-desk': BedDouble,
    revenue: ChartNoAxesCombined,
    finance: ReceiptText,
    housekeeping: Sparkles,
    fnb: UtensilsCrossed,
    guest: MessageCircle,
    connectivity: Wifi,
    portfolio: Building2,
    isolation: Layers,
    access: KeyRound,
    audit: FileCheck2,
    encryption: LockKeyhole,
    resilience: CloudOff,
    privacy: ShieldCheck,
    analytics: BarChart3,
    wallet: Wallet,
    calendar: CalendarCheck,
    database: Database,
    server: Server,
    globe: Globe2,
    mail: Mail,
    phone: Phone,
    pin: MapPin,
    check: CheckCircle2,
    people: HeartHandshake,
};

const icon = computed(() => icons[props.name] ?? Sparkles);
</script>

<template>
    <component :is="icon" :class="props.class" aria-hidden="true" />
</template>
