<script setup lang="ts">
import SeoHead from '@/components/marketing/SeoHead.vue';
import SectionHeading from '@/components/marketing/SectionHeading.vue';
import MarketingIcon from '@/components/marketing/MarketingIcon.vue';
import CtaBand from '@/components/marketing/CtaBand.vue';
import { Check } from '@lucide/vue';
import type { MarketingSeo } from '@/types/marketing';

const props = defineProps<{
    seo: MarketingSeo;
    security: {
        intro: string;
        pillars: { icon: string; title: string; copy: string }[];
        practices: string[];
        resilience: { title: string; copy: string }[];
    };
}>();
</script>

<template>
    <SeoHead :seo="props.seo" />

    <section class="border-line relative overflow-hidden border-b">
        <div
            class="marketing-grid pointer-events-none absolute inset-0 -z-10"
        />
        <div class="mx-auto w-full max-w-6xl px-5 py-16 lg:px-8 lg:py-24">
            <p
                class="text-brass text-xs font-semibold tracking-[0.18em] uppercase"
            >
                Security & trust
            </p>
            <h1
                class="font-display text-ink mt-3 max-w-3xl text-4xl leading-[1.05] tracking-tight sm:text-5xl lg:text-6xl"
            >
                Security that is enforced, not just promised.
            </h1>
            <p class="text-ink-soft mt-5 max-w-2xl text-base leading-relaxed">
                {{ security.intro }}
            </p>

            <div
                class="border-line bg-line mt-10 grid gap-px overflow-hidden rounded-xl border sm:grid-cols-3"
            >
                <div class="bg-surface px-5 py-5">
                    <p class="font-display text-ink text-2xl">Server-side</p>
                    <p class="text-ink-soft mt-1 text-xs">
                        authorization on every route
                    </p>
                </div>
                <div class="bg-surface px-5 py-5">
                    <p class="font-display text-ink text-2xl">Append-only</p>
                    <p class="text-ink-soft mt-1 text-xs">financial journal</p>
                </div>
                <div class="bg-surface px-5 py-5">
                    <p class="font-display text-ink text-2xl">
                        Tenant & branch
                    </p>
                    <p class="text-ink-soft mt-1 text-xs">
                        isolation by default
                    </p>
                </div>
            </div>
        </div>
    </section>

    <section>
        <div class="mx-auto w-full max-w-6xl px-5 py-20 lg:px-8 lg:py-24">
            <SectionHeading
                eyebrow="Controls"
                title="Six controls that carry the most weight."
            />

            <div class="mt-12 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                <article
                    v-for="pillar in security.pillars"
                    :key="pillar.title"
                    class="border-line bg-surface rounded-xl border p-6"
                >
                    <div
                        class="bg-brass-soft text-brass flex size-10 items-center justify-center rounded-lg"
                    >
                        <MarketingIcon :name="pillar.icon" class="size-5" />
                    </div>
                    <h3 class="text-ink mt-4 text-base font-semibold">
                        {{ pillar.title }}
                    </h3>
                    <p class="text-ink-soft mt-2 text-sm leading-relaxed">
                        {{ pillar.copy }}
                    </p>
                </article>
            </div>
        </div>
    </section>

    <section class="border-line bg-surface border-t">
        <div
            class="mx-auto grid w-full max-w-6xl gap-12 px-5 py-20 lg:grid-cols-[1fr_1fr] lg:px-8 lg:py-24"
        >
            <div>
                <SectionHeading
                    eyebrow="In practice"
                    title="What that looks like day to day."
                    copy="Controls are only useful if they hold up during a busy check-in, a month-end close, or an integration outage."
                />
                <ul class="mt-8 space-y-3">
                    <li
                        v-for="practice in security.practices"
                        :key="practice"
                        class="border-line bg-canvas text-ink-soft flex items-start gap-3 rounded-lg border px-4 py-3 text-sm"
                    >
                        <span
                            class="bg-palm/10 text-palm mt-0.5 flex size-4 shrink-0 items-center justify-center rounded-full"
                        >
                            <Check class="size-3" />
                        </span>
                        {{ practice }}
                    </li>
                </ul>
            </div>

            <div>
                <SectionHeading
                    eyebrow="Resilience"
                    title="Built to keep the desk open."
                />
                <div class="mt-8 space-y-4">
                    <article
                        v-for="item in security.resilience"
                        :key="item.title"
                        class="border-line bg-canvas rounded-xl border p-5"
                    >
                        <h3 class="text-ink text-sm font-semibold">
                            {{ item.title }}
                        </h3>
                        <p class="text-ink-soft mt-1.5 text-sm leading-relaxed">
                            {{ item.copy }}
                        </p>
                    </article>
                </div>

                <div
                    class="border-brass/40 bg-brass-soft mt-6 rounded-xl border p-5"
                >
                    <p class="text-ink text-sm font-semibold">
                        Reporting a vulnerability
                    </p>
                    <p class="text-ink-soft mt-1.5 text-sm leading-relaxed">
                        We welcome responsible disclosure. Send details to
                        <a
                            href="mailto:security@hospitalityos.ng"
                            class="text-palm underline underline-offset-2"
                        >
                            security@hospitalityos.ng
                        </a>
                        and we will acknowledge within two business days.
                    </p>
                </div>
            </div>
        </div>
    </section>

    <CtaBand />
</template>
