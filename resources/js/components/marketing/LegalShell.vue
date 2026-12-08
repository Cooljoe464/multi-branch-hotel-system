<script setup lang="ts">
import SeoHead from '@/components/marketing/SeoHead.vue';
import { Link } from '@inertiajs/vue3';
import type { MarketingSeo } from '@/types/marketing';
import { dpa, privacy, terms } from '@/routes/marketing/legal';

const props = defineProps<{
    seo: MarketingSeo;
    legal: { last_updated: string };
    title: string;
}>();

const links = [
    { label: 'Privacy policy', route: privacy },
    { label: 'Terms of service', route: terms },
    { label: 'Data processing', route: dpa },
];
</script>

<template>
    <SeoHead :seo="props.seo" />

    <section class="border-line border-b">
        <div class="mx-auto w-full max-w-6xl px-5 py-12 lg:px-8 lg:py-16">
            <p
                class="text-brass text-xs font-semibold tracking-[0.18em] uppercase"
            >
                Legal
            </p>
            <h1
                class="font-display text-ink mt-3 text-4xl leading-[1.05] tracking-tight sm:text-5xl"
            >
                {{ props.title }}
            </h1>
            <p class="text-ink-soft mt-3 text-xs">
                Last updated {{ props.legal.last_updated }}
            </p>

            <nav class="mt-6 flex flex-wrap gap-2" aria-label="Legal documents">
                <Link
                    v-for="link in links"
                    :key="link.label"
                    :href="link.route()"
                    class="border-line bg-surface text-ink-soft hover:border-ink/30 hover:text-ink rounded-full border px-3.5 py-1.5 text-xs transition"
                >
                    {{ link.label }}
                </Link>
            </nav>
        </div>
    </section>

    <section>
        <div class="mx-auto w-full max-w-6xl px-5 py-12 lg:px-8 lg:py-16">
            <div class="grid gap-10 lg:grid-cols-[0.32fr_1fr] lg:gap-16">
                <aside class="lg:sticky lg:top-24 lg:self-start">
                    <div
                        class="border-brass/40 bg-brass-soft rounded-xl border p-4"
                    >
                        <p class="text-ink text-xs font-semibold">
                            Draft — pending legal review
                        </p>
                        <p class="text-ink-soft mt-1.5 text-xs leading-relaxed">
                            This document is a working template and is being
                            reviewed by counsel. Do not treat it as final until
                            sign-off is published here.
                        </p>
                    </div>
                </aside>

                <article class="marketing-prose max-w-2xl">
                    <slot />
                </article>
            </div>
        </div>
    </section>
</template>
