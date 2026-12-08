<script setup lang="ts">
import { computed } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import { ArrowRight, ArrowUpRight, Check } from '@lucide/vue';
import SeoHead from '@/components/marketing/SeoHead.vue';
import SectionHeading from '@/components/marketing/SectionHeading.vue';
import MarketingStatStrip from '@/components/marketing/MarketingStatStrip.vue';
import PillarGrid from '@/components/marketing/PillarGrid.vue';
import ProductPreview from '@/components/marketing/ProductPreview.vue';
import DeepDive from '@/components/marketing/DeepDive.vue';
import IntegrationGrid from '@/components/marketing/IntegrationGrid.vue';
import FaqAccordion from '@/components/marketing/FaqAccordion.vue';
import CtaBand from '@/components/marketing/CtaBand.vue';
import { contact, pricing } from '@/routes/marketing';
import type { MarketingSeo } from '@/types/marketing';

type Plan = {
    key: string;
    name: string;
    monthly_price_minor: number;
    currency: string;
    description: string;
    highlights: string[];
    enterprise: boolean;
};

const props = defineProps<{
    seo: MarketingSeo;
    home: {
        hero: Record<string, string>;
        proof: { value: string; label: string }[];
        pillars: {
            icon: string;
            title: string;
            copy: string;
            points: string[];
        }[];
        deep_dives: {
            eyebrow: string;
            title: string;
            copy: string;
            points: string[];
            visual: string;
        }[];
        steps: { title: string; copy: string }[];
        integrations: { group: string; items: string[] }[];
        faq: { q: string; a: string }[];
        plans: Plan[];
        included: string[];
    };
}>();

const page = usePage();

const marketing = computed(
    () => page.props.marketing as Record<string, any> | undefined,
);

const featuredPlans = computed(() =>
    props.home.plans.filter((plan) => !plan.enterprise).slice(0, 3),
);

function money(minor: number, currency = 'NGN'): string {
    return new Intl.NumberFormat('en-NG', {
        style: 'currency',
        currency,
        maximumFractionDigits: 0,
    }).format(minor / 100);
}
</script>

<template>
    <SeoHead :seo="props.seo" />

    <section class="relative overflow-hidden">
        <div
            class="marketing-grid pointer-events-none absolute inset-0 -z-10"
        />

        <div
            class="mx-auto grid w-full max-w-6xl items-center gap-14 px-5 pt-16 pb-20 lg:grid-cols-[1.05fr_1fr] lg:gap-16 lg:px-8 lg:pt-24 lg:pb-28"
        >
            <div class="marketing-fade-up">
                <p
                    class="border-line bg-surface text-ink-soft inline-flex items-center gap-2 rounded-full border px-3 py-1.5 text-xs font-medium"
                >
                    <span class="bg-palm size-1.5 rounded-full" />
                    {{ home.hero.eyebrow }}
                </p>

                <h1
                    class="font-display text-ink mt-6 text-[2.75rem] leading-[1.02] tracking-tight sm:text-6xl lg:text-[4.25rem]"
                >
                    {{ home.hero.title }}
                </h1>

                <p
                    class="text-ink-soft mt-6 max-w-xl text-base leading-relaxed sm:text-lg"
                >
                    {{ home.hero.subtitle }}
                </p>

                <div class="mt-8 flex flex-wrap items-center gap-3">
                    <Link
                        :href="contact()"
                        class="bg-ink text-canvas hover:bg-palm focus-visible:ring-brass inline-flex items-center gap-2 rounded-full px-6 py-3 text-sm font-medium transition focus-visible:ring-2 focus-visible:outline-none"
                    >
                        {{ home.hero.primary_cta }}
                        <ArrowRight class="size-4" />
                    </Link>
                    <Link
                        :href="pricing()"
                        class="border-line text-ink hover:border-ink/30 focus-visible:ring-brass inline-flex items-center gap-2 rounded-full border px-6 py-3 text-sm font-medium transition focus-visible:ring-2 focus-visible:outline-none"
                    >
                        {{ home.hero.secondary_cta }}
                        <ArrowUpRight class="size-4" />
                    </Link>
                </div>

                <p class="text-ink-soft mt-5 text-xs tracking-wide">
                    {{ home.hero.note }}
                </p>
            </div>

            <div class="marketing-fade-up lg:pl-4">
                <ProductPreview />
            </div>
        </div>
    </section>

    <section class="border-line bg-surface border-y">
        <div class="mx-auto w-full max-w-6xl px-5 py-10 lg:px-8">
            <MarketingStatStrip :items="home.proof" />
        </div>
    </section>

    <section id="platform" class="scroll-mt-20">
        <div class="mx-auto w-full max-w-6xl px-5 py-20 lg:px-8 lg:py-24">
            <SectionHeading
                eyebrow="The platform"
                title="Every department, one operating system."
                copy="HospitalityOS replaces the spreadsheets, disconnected POS and after-hours phone calls with a single record of the property — from the first enquiry to the closed night audit."
            />

            <div class="mt-12">
                <PillarGrid :pillars="home.pillars" />
            </div>

            <div
                class="border-line bg-surface mt-10 flex flex-wrap items-center gap-x-6 gap-y-3 rounded-xl border px-5 py-4"
            >
                <p
                    class="text-ink text-xs font-semibold tracking-widest uppercase"
                >
                    Included on every plan
                </p>
                <ul class="flex flex-wrap gap-x-5 gap-y-2">
                    <li
                        v-for="item in home.included"
                        :key="item"
                        class="text-ink-soft flex items-center gap-1.5 text-xs"
                    >
                        <Check class="text-palm size-3.5" />
                        {{ item }}
                    </li>
                </ul>
            </div>
        </div>
    </section>

    <section class="border-line bg-surface border-t">
        <div
            class="mx-auto w-full max-w-6xl space-y-24 px-5 py-20 lg:px-8 lg:py-24"
        >
            <DeepDive
                v-for="(item, index) in home.deep_dives"
                :key="item.title"
                :item="item"
                :index="index"
            />
        </div>
    </section>

    <section id="how-it-works" class="scroll-mt-20">
        <div class="mx-auto w-full max-w-6xl px-5 py-20 lg:px-8 lg:py-24">
            <SectionHeading
                eyebrow="Onboarding"
                title="Live in weeks, not quarters."
                copy="A guided rollout that respects how a hotel actually operates: configure, migrate, train, then go live with a named contact beside you."
            />

            <ol class="mt-12 grid gap-6 md:grid-cols-3">
                <li
                    v-for="(step, index) in home.steps"
                    :key="step.title"
                    class="border-line bg-surface relative rounded-xl border p-6"
                >
                    <span
                        class="font-display text-brass/40 text-4xl leading-none"
                    >
                        0{{ index + 1 }}
                    </span>
                    <h3 class="text-ink mt-4 text-base font-semibold">
                        {{ step.title }}
                    </h3>
                    <p class="text-ink-soft mt-2 text-sm leading-relaxed">
                        {{ step.copy }}
                    </p>
                </li>
            </ol>
        </div>
    </section>

    <section
        id="integrations"
        class="border-line bg-surface scroll-mt-20 border-t"
    >
        <div class="mx-auto w-full max-w-6xl px-5 py-20 lg:px-8 lg:py-24">
            <div class="grid gap-10 lg:grid-cols-[0.85fr_1.15fr] lg:gap-16">
                <SectionHeading
                    eyebrow="Integrations"
                    title="Connects to the tools hotels already run."
                    copy="Payments, channels, accounting, locks, guest messaging and guest Wi-Fi — wired through isolated drivers with retries and failure visibility, not fragile scripts."
                />
                <IntegrationGrid :groups="home.integrations" />
            </div>
        </div>
    </section>

    <section class="border-line border-t">
        <div class="mx-auto w-full max-w-6xl px-5 py-20 lg:px-8 lg:py-24">
            <div class="flex flex-wrap items-end justify-between gap-4">
                <SectionHeading
                    eyebrow="Pricing"
                    title="Priced per property. No per-user fees."
                    copy="Start on the plan that matches your rooms and modules. Move up when the property does."
                />
                <Link
                    :href="pricing()"
                    class="text-palm hover:text-ink inline-flex items-center gap-1.5 text-sm font-medium transition"
                >
                    Compare all plans
                    <ArrowRight class="size-4" />
                </Link>
            </div>

            <div class="mt-10 grid gap-4 md:grid-cols-3">
                <article
                    v-for="plan in featuredPlans"
                    :key="plan.key"
                    class="border-line bg-surface flex flex-col rounded-xl border p-6"
                >
                    <h3
                        class="text-ink text-sm font-semibold tracking-widest uppercase"
                    >
                        {{ plan.name }}
                    </h3>
                    <p class="font-display text-ink mt-3 text-3xl leading-none">
                        {{ money(plan.monthly_price_minor, plan.currency) }}
                        <span
                            class="text-ink-soft font-sans text-xs font-normal"
                        >
                            / property / month
                        </span>
                    </p>
                    <p class="text-ink-soft mt-3 text-sm leading-relaxed">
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
                        :href="contact()"
                        class="border-line text-ink hover:border-ink/30 mt-6 inline-flex items-center justify-center gap-1.5 rounded-full border px-4 py-2.5 text-sm font-medium transition"
                    >
                        Book a demo
                        <ArrowRight class="size-3.5" />
                    </Link>
                </article>
            </div>

            <p class="text-ink-soft mt-6 text-xs">
                Multi-property groups run on Enterprise, with a consolidated
                group ledger, SSO and a dedicated onboarding contact.
                <Link
                    :href="pricing()"
                    class="text-palm underline underline-offset-2"
                >
                    See what is included </Link
                >.
            </p>
        </div>
    </section>

    <section class="border-line bg-surface border-t">
        <div class="mx-auto w-full max-w-3xl px-5 py-20 lg:px-8 lg:py-24">
            <SectionHeading
                eyebrow="Questions"
                title="Answers before the first call."
                align="center"
            />
            <div class="mt-10">
                <FaqAccordion :items="home.faq" />
            </div>
        </div>
    </section>

    <CtaBand />
</template>
