<script setup lang="ts">
import { computed } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import { ArrowUpRight, Mail, MapPin, Phone } from '@lucide/vue';
import MarketingWordmark from './MarketingWordmark.vue';
import { openConsentSettings } from '@/lib/analytics';
import { contact, pricing, security } from '@/routes/marketing';
import { dpa, privacy, terms } from '@/routes/marketing/legal';

const marketing = computed(
    () => usePage().props.marketing as Record<string, any> | undefined,
);

const sales = computed(() => marketing.value?.sales ?? {});
const year = new Date().getFullYear();

const whatsappUrl = computed(() =>
    sales.value.whatsapp
        ? `https://wa.me/${String(sales.value.whatsapp).replace(/\D/g, '')}`
        : null,
);
</script>

<template>
    <footer class="border-line bg-surface border-t">
        <div
            class="mx-auto grid w-full max-w-6xl gap-12 px-5 py-16 lg:grid-cols-[1.3fr_1fr_1fr_1fr] lg:px-8"
        >
            <div>
                <MarketingWordmark />
                <p class="text-ink-soft mt-4 max-w-xs text-sm leading-relaxed">
                    {{
                        marketing?.brand?.tagline ??
                        'The operating system for multi-property hospitality.'
                    }}
                </p>
                <div class="text-ink-soft mt-6 space-y-2 text-sm">
                    <a
                        v-if="sales.email"
                        :href="`mailto:${sales.email}`"
                        class="hover:text-ink flex items-center gap-2 transition"
                    >
                        <Mail class="size-4" /> {{ sales.email }}
                    </a>
                    <a
                        v-if="sales.phone"
                        :href="`tel:${sales.phone}`"
                        class="hover:text-ink flex items-center gap-2 transition"
                    >
                        <Phone class="size-4" /> {{ sales.phone }}
                    </a>
                    <p v-if="sales.address" class="flex items-start gap-2">
                        <MapPin class="mt-0.5 size-4 shrink-0" />
                        <span>{{ sales.address }}</span>
                    </p>
                </div>
            </div>

            <div>
                <p
                    class="text-ink text-xs font-semibold tracking-widest uppercase"
                >
                    Platform
                </p>
                <ul class="text-ink-soft mt-4 space-y-2.5 text-sm">
                    <li>
                        <Link
                            :href="'/#platform'"
                            class="hover:text-ink transition"
                        >
                            Capabilities
                        </Link>
                    </li>
                    <li>
                        <Link
                            :href="'/#how-it-works'"
                            class="hover:text-ink transition"
                        >
                            How it works
                        </Link>
                    </li>
                    <li>
                        <Link
                            :href="'/#integrations'"
                            class="hover:text-ink transition"
                        >
                            Integrations
                        </Link>
                    </li>
                    <li>
                        <Link
                            :href="pricing()"
                            class="hover:text-ink transition"
                        >
                            Pricing
                        </Link>
                    </li>
                </ul>
            </div>

            <div>
                <p
                    class="text-ink text-xs font-semibold tracking-widest uppercase"
                >
                    Company
                </p>
                <ul class="text-ink-soft mt-4 space-y-2.5 text-sm">
                    <li>
                        <Link
                            :href="security()"
                            class="hover:text-ink transition"
                        >
                            Security & trust
                        </Link>
                    </li>
                    <li>
                        <Link
                            :href="contact()"
                            class="hover:text-ink transition"
                        >
                            Book a demo
                        </Link>
                    </li>
                    <li>
                        <a
                            v-if="whatsappUrl"
                            :href="whatsappUrl"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="hover:text-ink inline-flex items-center gap-1 transition"
                        >
                            WhatsApp
                            <ArrowUpRight class="size-3" />
                        </a>
                    </li>
                    <li>
                        <a
                            href="/healthz"
                            class="hover:text-ink inline-flex items-center gap-1 transition"
                        >
                            System status
                            <ArrowUpRight class="size-3" />
                        </a>
                    </li>
                </ul>
            </div>

            <div>
                <p
                    class="text-ink text-xs font-semibold tracking-widest uppercase"
                >
                    Legal
                </p>
                <ul class="text-ink-soft mt-4 space-y-2.5 text-sm">
                    <li>
                        <Link
                            :href="privacy()"
                            class="hover:text-ink transition"
                        >
                            Privacy policy
                        </Link>
                    </li>
                    <li>
                        <Link :href="terms()" class="hover:text-ink transition">
                            Terms of service
                        </Link>
                    </li>
                    <li>
                        <Link :href="dpa()" class="hover:text-ink transition">
                            Data processing
                        </Link>
                    </li>
                    <li>
                        <button
                            type="button"
                            class="hover:text-ink text-left transition"
                            @click="openConsentSettings"
                        >
                            Cookie settings
                        </button>
                    </li>
                </ul>
            </div>
        </div>

        <div class="border-line border-t">
            <div
                class="text-ink-soft mx-auto flex w-full max-w-6xl flex-col gap-3 px-5 py-6 text-xs sm:flex-row sm:items-center sm:justify-between lg:px-8"
            >
                <p>
                    © {{ year }} {{ sales.legal_entity ?? 'HospitalityOS' }}.
                    All rights reserved.
                </p>
                <p v-if="sales.support_hours">
                    Sales support: {{ sales.support_hours }}
                </p>
            </div>
        </div>
    </footer>
</template>
