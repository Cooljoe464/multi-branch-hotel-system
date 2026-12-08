<script setup lang="ts">
import { computed } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import { ArrowRight, MessageCircle } from '@lucide/vue';
import { contact } from '@/routes/marketing';

const marketing = computed(
    () => usePage().props.marketing as Record<string, any> | undefined,
);

const whatsappUrl = computed(() =>
    marketing.value?.sales?.whatsapp
        ? `https://wa.me/${String(marketing.value.sales.whatsapp).replace(/\D/g, '')}`
        : null,
);
</script>

<template>
    <section class="border-line bg-ink text-canvas border-y">
        <div
            class="mx-auto grid w-full max-w-6xl gap-8 px-5 py-16 lg:grid-cols-[1.4fr_1fr] lg:items-center lg:px-8 lg:py-20"
        >
            <div>
                <p
                    class="text-brass text-xs font-semibold tracking-[0.18em] uppercase"
                >
                    Ready when you are
                </p>
                <h2
                    class="font-display mt-3 text-3xl leading-[1.1] tracking-tight sm:text-4xl lg:text-5xl"
                >
                    See HospitalityOS with your own property data.
                </h2>
                <p class="text-canvas/70 mt-4 max-w-xl text-sm leading-relaxed">
                    A guided walkthrough of the workflows your team runs every
                    day — front desk, night audit, housekeeping, finance and the
                    guest journey. No slide deck.
                </p>
            </div>
            <div class="flex flex-col gap-3 sm:flex-row lg:flex-col">
                <Link
                    :href="contact()"
                    class="bg-brass text-ink hover:bg-brass/90 focus-visible:ring-canvas inline-flex items-center justify-center gap-2 rounded-full px-6 py-3 text-sm font-medium transition focus-visible:ring-2 focus-visible:outline-none"
                >
                    Book a demo
                    <ArrowRight class="size-4" />
                </Link>
                <a
                    v-if="whatsappUrl"
                    :href="whatsappUrl"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="border-canvas/25 text-canvas hover:border-canvas/60 focus-visible:ring-brass inline-flex items-center justify-center gap-2 rounded-full border px-6 py-3 text-sm font-medium transition focus-visible:ring-2 focus-visible:outline-none"
                >
                    <MessageCircle class="size-4" />
                    Chat on WhatsApp
                </a>
            </div>
        </div>
    </section>
</template>
