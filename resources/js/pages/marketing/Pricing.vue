<script setup lang="ts">
import { computed, ref } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import { ArrowRight, Check } from '@lucide/vue';
import SeoHead from '@/components/marketing/SeoHead.vue';
import SectionHeading from '@/components/marketing/SectionHeading.vue';
import FaqAccordion from '@/components/marketing/FaqAccordion.vue';
import CtaBand from '@/components/marketing/CtaBand.vue';
import { contact } from '@/routes/marketing';
import type { MarketingSeo } from '@/types/marketing';

type Plan = {
    key: string;
    name: string;
    monthly_price_minor: number;
    annual_price_minor: number;
    annual_monthly_equivalent_minor: number;
    currency: string;
    description: string;
    highlights: string[];
    enterprise: boolean;
};

type Addon = {
    key: string;
    name: string;
    description: string | null;
    monthly_price_minor: number;
    annual_price_minor: number;
    currency: string;
};

const props = defineProps<{
    seo: MarketingSeo;
    plans: Plan[];
    addons: Addon[];
    included: string[];
    faq: { q: string; a: string }[];
}>();

const page = usePage();
const interval = ref<'monthly' | 'annual'>('monthly');

const discount = computed(() => {
    const marketing = page.props.marketing as Record<string, any> | undefined;

    return Number(marketing?.annual_discount_percent ?? 0);
});

function money(minor: number, currency = 'NGN'): string {
    return new Intl.NumberFormat('en-NG', {
        style: 'currency',
        currency,
        maximumFractionDigits: 0,
    }).format(minor / 100);
}

function priceFor(plan: Plan): string {
    if (plan.enterprise) {
        return 'Custom';
    }

    return money(
        interval.value === 'annual'
            ? plan.annual_monthly_equivalent_minor
            : plan.monthly_price_minor,
        plan.currency,
    );
}

function captionFor(plan: Plan): string {
    if (plan.enterprise) {
        return 'Annual contract, scoped to your portfolio';
    }

    return interval.value === 'annual'
        ? `${money(plan.annual_price_minor, plan.currency)} billed yearly`
        : 'Billed monthly, per property';
}

const comparison = [
    {
        label: 'Properties',
        starter: '1',
        growth: '1',
        professional: '1',
        enterprise: 'Up to 50',
    },
    {
        label: 'Rooms',
        starter: '15',
        growth: '50',
        professional: '100',
        enterprise: 'Up to 1,000',
    },
    {
        label: 'Reservations, front desk & folios',
        starter: true,
        growth: true,
        professional: true,
        enterprise: true,
    },
    {
        label: 'Housekeeping, guest profiles & reporting',
        starter: true,
        growth: true,
        professional: true,
        enterprise: true,
    },
    {
        label: 'Rates & availability',
        starter: true,
        growth: true,
        professional: true,
        enterprise: true,
    },
    {
        label: 'Paid add-ons (E-invoice, POS, locks, Wi-Fi, concierge, channels)',
        starter: 'Available',
        growth: 'Available',
        professional: 'Available',
        enterprise: 'Available',
    },
    {
        label: 'Consolidated group ledger',
        starter: false,
        growth: false,
        professional: false,
        enterprise: true,
    },
    {
        label: 'SSO & security review',
        starter: false,
        growth: false,
        professional: false,
        enterprise: true,
    },
];

const columns: {
    key: 'starter' | 'growth' | 'professional' | 'enterprise';
    label: string;
}[] = [
    { key: 'starter', label: 'Starter' },
    { key: 'growth', label: 'Growth' },
    { key: 'professional', label: 'Professional' },
    { key: 'enterprise', label: 'Enterprise' },
];
</script>

<template>
    <SeoHead :seo="props.seo" />

    <section class="border-line relative overflow-hidden border-b">
        <div
            class="marketing-grid pointer-events-none absolute inset-0 -z-10"
        />
        <div
            class="mx-auto w-full max-w-6xl px-5 py-16 text-center lg:px-8 lg:py-20"
        >
            <p
                class="text-brass text-xs font-semibold tracking-[0.18em] uppercase"
            >
                Pricing
            </p>
            <h1
                class="font-display text-ink mx-auto mt-3 max-w-3xl text-4xl leading-[1.05] tracking-tight sm:text-5xl lg:text-6xl"
            >
                Priced per property, so the math stays simple.
            </h1>
            <p
                class="text-ink-soft mx-auto mt-5 max-w-2xl text-base leading-relaxed"
            >
                No per-user fees, no surprise module charges. Choose the plan
                that fits your rooms today, and move up when the property grows.
            </p>

            <div
                class="border-line bg-surface mt-8 inline-flex items-center rounded-full border p-1"
                role="group"
                aria-label="Billing interval"
            >
                <button
                    type="button"
                    class="rounded-full px-4 py-2 text-sm font-medium transition"
                    :class="
                        interval === 'monthly'
                            ? 'bg-ink text-canvas'
                            : 'text-ink-soft hover:text-ink'
                    "
                    :aria-pressed="interval === 'monthly'"
                    @click="interval = 'monthly'"
                >
                    Monthly
                </button>
                <button
                    type="button"
                    class="inline-flex items-center gap-2 rounded-full px-4 py-2 text-sm font-medium transition"
                    :class="
                        interval === 'annual'
                            ? 'bg-ink text-canvas'
                            : 'text-ink-soft hover:text-ink'
                    "
                    :aria-pressed="interval === 'annual'"
                    @click="interval = 'annual'"
                >
                    Annual
                    <span
                        v-if="discount > 0"
                        class="rounded-full px-2 py-0.5 text-[10px] font-semibold"
                        :class="
                            interval === 'annual'
                                ? 'bg-brass text-ink'
                                : 'bg-brass-soft text-brass'
                        "
                    >
                        Save {{ discount }}%
                    </span>
                </button>
            </div>
            <p v-if="interval === 'annual'" class="text-ink-soft mt-3 text-xs">
                Annual billing is confirmed during onboarding.
            </p>
        </div>
    </section>

    <section>
        <div class="mx-auto w-full max-w-6xl px-5 py-16 lg:px-8 lg:py-20">
            <div class="grid gap-4 lg:grid-cols-4">
                <article
                    v-for="plan in plans"
                    :key="plan.key"
                    class="bg-surface flex flex-col rounded-xl border p-6"
                    :class="
                        plan.key === 'professional'
                            ? 'border-brass ring-brass/30 ring-1'
                            : 'border-line'
                    "
                >
                    <div class="flex items-center justify-between">
                        <h2
                            class="text-ink text-sm font-semibold tracking-widest uppercase"
                        >
                            {{ plan.name }}
                        </h2>
                        <span
                            v-if="plan.key === 'professional'"
                            class="bg-brass-soft text-brass rounded-full px-2.5 py-1 text-[10px] font-semibold"
                        >
                            Most chosen
                        </span>
                    </div>

                    <p class="font-display text-ink mt-4 text-4xl leading-none">
                        {{ priceFor(plan) }}
                    </p>
                    <p class="text-ink-soft mt-2 text-xs">
                        {{ captionFor(plan) }}
                    </p>
                    <p class="text-ink-soft mt-4 text-sm leading-relaxed">
                        {{ plan.description }}
                    </p>

                    <ul class="border-line mt-5 flex-1 space-y-2 border-t pt-5">
                        <li
                            v-for="item in plan.highlights"
                            :key="item"
                            class="text-ink-soft flex items-start gap-2 text-xs"
                        >
                            <Check class="text-palm mt-0.5 size-3.5 shrink-0" />
                            {{ item }}
                        </li>
                    </ul>

                    <Link
                        :href="contact({ query: { plan: plan.key, interval } })"
                        class="focus-visible:ring-brass mt-6 inline-flex items-center justify-center gap-1.5 rounded-full px-4 py-2.5 text-sm font-medium transition focus-visible:ring-2 focus-visible:outline-none"
                        :class="
                            plan.key === 'professional'
                                ? 'bg-ink text-canvas hover:bg-palm'
                                : 'border-line text-ink hover:border-ink/30 border'
                        "
                    >
                        {{ plan.enterprise ? 'Talk to sales' : 'Book a demo' }}
                        <ArrowRight class="size-3.5" />
                    </Link>
                </article>
            </div>

            <div
                class="border-line bg-surface mt-8 flex flex-wrap items-center justify-center gap-x-6 gap-y-2 rounded-xl border px-5 py-4"
            >
                <p
                    class="text-ink text-xs font-semibold tracking-widest uppercase"
                >
                    Every plan includes
                </p>
                <ul class="flex flex-wrap justify-center gap-x-5 gap-y-2">
                    <li
                        v-for="item in included"
                        :key="item"
                        class="text-ink-soft flex items-center gap-1.5 text-xs"
                    >
                        <Check class="text-palm size-3.5" />
                        {{ item }}
                    </li>
                </ul>
            </div>

            <div v-if="addons.length > 0" class="mt-10">
                <SectionHeading
                    eyebrow="Add-ons"
                    title="Priced per branch, on any plan."
                    copy="Every plan includes the core operations. Add the extras a property actually needs, monthly or annually."
                />
                <div class="mt-6 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                    <article
                        v-for="addon in addons"
                        :key="addon.key"
                        class="border-line bg-surface rounded-xl border p-4"
                    >
                        <h3 class="text-ink text-sm font-semibold">
                            {{ addon.name }}
                        </h3>
                        <p
                            v-if="addon.description"
                            class="text-ink-soft mt-1 text-xs leading-relaxed"
                        >
                            {{ addon.description }}
                        </p>
                        <p
                            class="text-ink mt-3 text-sm font-semibold tabular-nums"
                        >
                            {{
                                interval === 'annual'
                                    ? money(
                                          addon.annual_price_minor,
                                          addon.currency,
                                      ) + '/year'
                                    : money(
                                          addon.monthly_price_minor,
                                          addon.currency,
                                      ) + '/month'
                            }}
                        </p>
                    </article>
                </div>
            </div>
        </div>
    </section>

    <section class="border-line bg-surface border-t">
        <div class="mx-auto w-full max-w-6xl px-5 py-16 lg:px-8 lg:py-20">
            <SectionHeading
                eyebrow="Compare"
                title="What changes between plans."
                copy="Limits and modules, side by side. Anything you need that is not listed here, ask us — we scope Enterprise around the portfolio."
            />

            <div class="mt-10 overflow-x-auto">
                <table class="w-full min-w-[720px] border-collapse text-sm">
                    <thead>
                        <tr class="border-line border-b text-left">
                            <th
                                class="text-ink-soft py-3 pr-4 text-xs font-semibold tracking-widest uppercase"
                            >
                                Feature
                            </th>
                            <th
                                v-for="column in columns"
                                :key="column.key"
                                class="text-ink px-4 py-3 text-center text-xs font-semibold tracking-widest uppercase"
                            >
                                {{ column.label }}
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="row in comparison"
                            :key="row.label"
                            class="border-line/70 border-b"
                        >
                            <th
                                scope="row"
                                class="text-ink-soft py-3 pr-4 text-left text-sm font-normal"
                            >
                                {{ row.label }}
                            </th>
                            <td
                                v-for="column in columns"
                                :key="column.key"
                                class="text-ink px-4 py-3 text-center text-sm"
                            >
                                <template
                                    v-if="typeof row[column.key] === 'boolean'"
                                >
                                    <Check
                                        v-if="row[column.key]"
                                        class="text-palm mx-auto size-4"
                                    />
                                    <span v-else class="text-ink-soft/50"
                                        >—</span
                                    >
                                </template>
                                <template v-else>
                                    {{ row[column.key] }}
                                </template>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <p class="text-ink-soft mt-6 max-w-2xl text-xs leading-relaxed">
                Prices are in Nigerian Naira and billed per property. Annual
                billing carries a {{ discount }}% discount and is confirmed at
                onboarding. Enterprise pricing is quoted against your portfolio
                and contract term.
            </p>
        </div>
    </section>

    <section class="border-line border-t">
        <div class="mx-auto w-full max-w-3xl px-5 py-16 lg:px-8 lg:py-20">
            <SectionHeading
                eyebrow="Questions"
                title="Pricing, answered."
                align="center"
            />
            <div class="mt-10">
                <FaqAccordion :items="faq" />
            </div>
        </div>
    </section>

    <CtaBand />
</template>
