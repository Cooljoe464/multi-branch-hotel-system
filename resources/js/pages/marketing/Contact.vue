<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { Link, useForm, usePage } from '@inertiajs/vue3';

import {
    ArrowRight,
    CheckCircle2,
    Mail,
    MapPin,
    MessageCircle,
    Phone,
} from '@lucide/vue';
import SeoHead from '@/components/marketing/SeoHead.vue';
import { store } from '@/routes/marketing/demo';
import { privacy } from '@/routes/marketing/legal';
import type { MarketingSeo } from '@/types/marketing';

const props = defineProps<{
    seo: MarketingSeo;
    plans: { key: string; name: string }[];
    turnstile?: { site_key: string } | null;
}>();

const page = usePage();

const marketing = computed(
    () => page.props.marketing as Record<string, any> | undefined,
);
const sales = computed(() => marketing.value?.sales ?? {});

const submitted = computed(() => page.flash?.demo_submitted === true);

const query = computed(() => page.url.split('?')[1] ?? '');
const params = new URLSearchParams(query.value);
const preferredPlan = params.get('plan') ?? '';
const preferredInterval =
    params.get('interval') === 'annual' ? 'annual' : 'monthly';

const startedAt = ref(Date.now());

const turnstileSiteKey = computed(() => props.turnstile?.site_key ?? '');
const turnstileToken = ref('');
let turnstileWidgetId: string | number | null = null;

function turnstileRender(): void {
    const turnstile = (
        window as unknown as {
            turnstile?: {
                render: (
                    id: string,
                    options: Record<string, unknown>,
                ) => string;
            };
        }
    ).turnstile;

    if (!turnstile || turnstileSiteKey.value === '') {
        return;
    }

    turnstileWidgetId = turnstile.render('turnstile-demo-widget', {
        sitekey: turnstileSiteKey.value,
        callback: (token: string) => {
            turnstileToken.value = token;
        },
        'error-callback': () => {
            turnstileToken.value = '';
        },
    });
}

function loadTurnstile(): void {
    if (
        turnstileSiteKey.value === '' ||
        document.getElementById('turnstile-demo-widget') === null
    ) {
        return;
    }

    const existing = (window as unknown as { turnstile?: unknown }).turnstile;

    if (existing) {
        turnstileRender();

        return;
    }

    const script = document.createElement('script');
    script.src = `https://challenges.cloudflare.com/turnstile/v0/api.js?render=${turnstileSiteKey.value}`;
    script.async = true;
    script.onload = () => turnstileRender();
    document.head.appendChild(script);
}

const form = useForm({
    name: '',
    email: '',
    phone: '',
    company: '',
    properties_count: null as number | null,
    rooms_count: null as number | null,
    billing_interval: preferredInterval as 'monthly' | 'annual',
    message: '',
    consent: false as boolean,
    website: '',
    started_at: startedAt.value,
    turnstile_token: '',
});

const planName = computed(
    () => props.plans.find((plan) => plan.key === preferredPlan)?.name ?? null,
);

onMounted(() => {
    startedAt.value = Date.now();
    form.started_at = startedAt.value;
    loadTurnstile();
});

function submit(): void {
    form.turnstile_token = turnstileToken.value;
    form.post(store.url(), {
        preserveScroll: true,
        onSuccess: () => {
            turnstileToken.value = '';
            form.reset(
                'name',
                'email',
                'phone',
                'company',
                'properties_count',
                'rooms_count',
                'message',
                'consent',
                'turnstile_token',
            );
        },
    });
}

const whatsappUrl = computed(() =>
    sales.value.whatsapp
        ? `https://wa.me/${String(sales.value.whatsapp).replace(/\D/g, '')}`
        : null,
);
</script>

<template>
    <SeoHead :seo="props.seo" />

    <section class="border-line border-b">
        <div class="mx-auto w-full max-w-6xl px-5 py-14 lg:px-8 lg:py-20">
            <div class="grid gap-12 lg:grid-cols-[1fr_1.1fr] lg:gap-16">
                <div>
                    <p
                        class="text-brass text-xs font-semibold tracking-[0.18em] uppercase"
                    >
                        Book a demo
                    </p>
                    <h1
                        class="font-display text-ink mt-3 text-4xl leading-[1.05] tracking-tight sm:text-5xl"
                    >
                        See it running on a real property.
                    </h1>
                    <p
                        class="text-ink-soft mt-5 max-w-md text-base leading-relaxed"
                    >
                        Tell us about your hotel or group and we will schedule a
                        guided walkthrough — front desk, night audit,
                        housekeeping, finance and the guest journey. No slide
                        deck.
                    </p>

                    <div class="mt-8 space-y-3 text-sm">
                        <a
                            v-if="sales.email"
                            :href="`mailto:${sales.email}`"
                            class="text-ink-soft hover:text-ink flex items-center gap-3 transition"
                        >
                            <span
                                class="bg-brass-soft text-brass flex size-9 items-center justify-center rounded-full"
                            >
                                <Mail class="size-4" />
                            </span>
                            {{ sales.email }}
                        </a>
                        <a
                            v-if="sales.phone"
                            :href="`tel:${sales.phone}`"
                            class="text-ink-soft hover:text-ink flex items-center gap-3 transition"
                        >
                            <span
                                class="bg-brass-soft text-brass flex size-9 items-center justify-center rounded-full"
                            >
                                <Phone class="size-4" />
                            </span>
                            {{ sales.phone }}
                        </a>
                        <a
                            v-if="whatsappUrl"
                            :href="whatsappUrl"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="text-ink-soft hover:text-ink flex items-center gap-3 transition"
                        >
                            <span
                                class="bg-brass-soft text-brass flex size-9 items-center justify-center rounded-full"
                            >
                                <MessageCircle class="size-4" />
                            </span>
                            Chat on WhatsApp
                        </a>
                        <p
                            v-if="sales.address"
                            class="text-ink-soft flex items-start gap-3"
                        >
                            <span
                                class="bg-brass-soft text-brass flex size-9 shrink-0 items-center justify-center rounded-full"
                            >
                                <MapPin class="size-4" />
                            </span>
                            <span class="pt-2">{{ sales.address }}</span>
                        </p>
                    </div>

                    <p
                        v-if="sales.support_hours"
                        class="text-ink-soft mt-8 text-xs"
                    >
                        Sales support: {{ sales.support_hours }}
                    </p>
                </div>

                <div>
                    <div
                        v-if="submitted"
                        class="border-palm/40 bg-palm/5 rounded-xl border p-8"
                        role="status"
                    >
                        <CheckCircle2 class="text-palm size-8" />
                        <h2 class="font-display text-ink mt-4 text-2xl">
                            Request received.
                        </h2>
                        <p class="text-ink-soft mt-2 text-sm leading-relaxed">
                            Thank you — we have your details. A member of the
                            team will reach out within one business day to
                            schedule your demo.
                        </p>
                    </div>

                    <form
                        v-else
                        class="border-line bg-surface rounded-xl border p-6 sm:p-8"
                        novalidate
                        @submit.prevent="submit"
                    >
                        <p
                            v-if="planName"
                            class="bg-brass-soft text-ink mb-5 rounded-lg px-4 py-3 text-xs"
                        >
                            You are enquiring about the
                            <strong>{{ planName }}</strong> plan ({{
                                form.billing_interval
                            }}
                            billing).
                        </p>

                        <div class="grid gap-4 sm:grid-cols-2">
                            <div class="sm:col-span-1">
                                <label
                                    for="name"
                                    class="text-ink text-xs font-medium"
                                >
                                    Full name
                                </label>
                                <input
                                    id="name"
                                    v-model="form.name"
                                    type="text"
                                    autocomplete="name"
                                    class="border-line bg-canvas text-ink focus:border-brass focus:ring-brass/30 mt-1.5 w-full rounded-lg border px-3 py-2.5 text-sm transition outline-none focus:ring-2"
                                />
                                <p
                                    v-if="form.errors.name"
                                    class="text-destructive mt-1 text-xs"
                                >
                                    {{ form.errors.name }}
                                </p>
                            </div>

                            <div class="sm:col-span-1">
                                <label
                                    for="email"
                                    class="text-ink text-xs font-medium"
                                >
                                    Work email
                                </label>
                                <input
                                    id="email"
                                    v-model="form.email"
                                    type="email"
                                    autocomplete="email"
                                    class="border-line bg-canvas text-ink focus:border-brass focus:ring-brass/30 mt-1.5 w-full rounded-lg border px-3 py-2.5 text-sm transition outline-none focus:ring-2"
                                />
                                <p
                                    v-if="form.errors.email"
                                    class="text-destructive mt-1 text-xs"
                                >
                                    {{ form.errors.email }}
                                </p>
                            </div>

                            <div class="sm:col-span-1">
                                <label
                                    for="company"
                                    class="text-ink text-xs font-medium"
                                >
                                    Hotel or group
                                </label>
                                <input
                                    id="company"
                                    v-model="form.company"
                                    type="text"
                                    autocomplete="organization"
                                    class="border-line bg-canvas text-ink focus:border-brass focus:ring-brass/30 mt-1.5 w-full rounded-lg border px-3 py-2.5 text-sm transition outline-none focus:ring-2"
                                />
                                <p
                                    v-if="form.errors.company"
                                    class="text-destructive mt-1 text-xs"
                                >
                                    {{ form.errors.company }}
                                </p>
                            </div>

                            <div class="sm:col-span-1">
                                <label
                                    for="phone"
                                    class="text-ink text-xs font-medium"
                                >
                                    Phone
                                    <span class="text-ink-soft"
                                        >(optional)</span
                                    >
                                </label>
                                <input
                                    id="phone"
                                    v-model="form.phone"
                                    type="tel"
                                    autocomplete="tel"
                                    class="border-line bg-canvas text-ink focus:border-brass focus:ring-brass/30 mt-1.5 w-full rounded-lg border px-3 py-2.5 text-sm transition outline-none focus:ring-2"
                                />
                                <p
                                    v-if="form.errors.phone"
                                    class="text-destructive mt-1 text-xs"
                                >
                                    {{ form.errors.phone }}
                                </p>
                            </div>

                            <div class="sm:col-span-1">
                                <label
                                    for="properties"
                                    class="text-ink text-xs font-medium"
                                >
                                    Properties
                                </label>
                                <input
                                    id="properties"
                                    v-model.number="form.properties_count"
                                    type="number"
                                    min="1"
                                    class="border-line bg-canvas text-ink focus:border-brass focus:ring-brass/30 mt-1.5 w-full rounded-lg border px-3 py-2.5 text-sm transition outline-none focus:ring-2"
                                />
                                <p
                                    v-if="form.errors.properties_count"
                                    class="text-destructive mt-1 text-xs"
                                >
                                    {{ form.errors.properties_count }}
                                </p>
                            </div>

                            <div class="sm:col-span-1">
                                <label
                                    for="rooms"
                                    class="text-ink text-xs font-medium"
                                >
                                    Rooms
                                </label>
                                <input
                                    id="rooms"
                                    v-model.number="form.rooms_count"
                                    type="number"
                                    min="1"
                                    class="border-line bg-canvas text-ink focus:border-brass focus:ring-brass/30 mt-1.5 w-full rounded-lg border px-3 py-2.5 text-sm transition outline-none focus:ring-2"
                                />
                                <p
                                    v-if="form.errors.rooms_count"
                                    class="text-destructive mt-1 text-xs"
                                >
                                    {{ form.errors.rooms_count }}
                                </p>
                            </div>

                            <div class="sm:col-span-2">
                                <label class="text-ink text-xs font-medium">
                                    Preferred billing
                                </label>
                                <div class="mt-1.5 flex gap-2">
                                    <button
                                        v-for="option in [
                                            'monthly',
                                            'annual',
                                        ] as const"
                                        :key="option"
                                        type="button"
                                        class="flex-1 rounded-lg border px-3 py-2 text-sm capitalize transition"
                                        :class="
                                            form.billing_interval === option
                                                ? 'border-brass bg-brass-soft text-ink'
                                                : 'border-line text-ink-soft hover:border-ink/30'
                                        "
                                        @click="form.billing_interval = option"
                                    >
                                        {{ option }}
                                    </button>
                                </div>
                                <p
                                    v-if="form.errors.billing_interval"
                                    class="text-destructive mt-1 text-xs"
                                >
                                    {{ form.errors.billing_interval }}
                                </p>
                            </div>

                            <div class="sm:col-span-2">
                                <label
                                    for="message"
                                    class="text-ink text-xs font-medium"
                                >
                                    Anything we should know?
                                    <span class="text-ink-soft"
                                        >(optional)</span
                                    >
                                </label>
                                <textarea
                                    id="message"
                                    v-model="form.message"
                                    rows="3"
                                    class="border-line bg-canvas text-ink focus:border-brass focus:ring-brass/30 mt-1.5 w-full rounded-lg border px-3 py-2.5 text-sm transition outline-none focus:ring-2"
                                />
                                <p
                                    v-if="form.errors.message"
                                    class="text-destructive mt-1 text-xs"
                                >
                                    {{ form.errors.message }}
                                </p>
                            </div>
                        </div>

                        <div class="absolute -left-[9999px]" aria-hidden="true">
                            <label for="website">Website</label>
                            <input
                                id="website"
                                v-model="form.website"
                                type="text"
                                tabindex="-1"
                                autocomplete="off"
                            />
                        </div>

                        <label
                            class="text-ink-soft mt-5 flex items-start gap-2.5 text-xs leading-relaxed"
                        >
                            <input
                                v-model="form.consent"
                                type="checkbox"
                                class="border-line text-brass focus:ring-brass mt-0.5 size-4 rounded"
                            />
                            <span>
                                I agree to be contacted about my demo request,
                                and I have read the
                                <Link
                                    :href="privacy().url"
                                    class="text-palm underline underline-offset-2"
                                >
                                    privacy policy </Link
                                >.
                            </span>
                        </label>
                        <p
                            v-if="form.errors.consent"
                            class="text-destructive mt-1 text-xs"
                        >
                            {{ form.errors.consent }}
                        </p>

                        <p
                            v-if="form.errors.website"
                            class="text-destructive mt-2 text-xs"
                        >
                            {{ form.errors.website }}
                        </p>

                        <button
                            type="submit"
                            :disabled="form.processing"
                            class="bg-ink text-canvas hover:bg-palm focus-visible:ring-brass mt-6 inline-flex w-full items-center justify-center gap-2 rounded-full px-6 py-3 text-sm font-medium transition focus-visible:ring-2 focus-visible:outline-none disabled:opacity-60"
                        >
                            {{
                                form.processing ? 'Sending…' : 'Request my demo'
                            }}
                            <ArrowRight
                                v-if="!form.processing"
                                class="size-4"
                            />
                        </button>
                        <p class="text-ink-soft mt-3 text-center text-[11px]">
                            We reply within one business day. Your details are
                            never sold or shared.
                        </p>

                        <div v-if="turnstileSiteKey !== ''" class="mt-6">
                            <div
                                id="turnstile-demo-widget"
                                class="inline-block"
                            ></div>
                            <p
                                v-if="form.errors.turnstile_token"
                                class="text-destructive mt-2 text-xs"
                            >
                                {{ form.errors.turnstile_token }}
                            </p>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </section>
</template>
