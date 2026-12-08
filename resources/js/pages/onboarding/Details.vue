<script setup lang="ts">
import { Head, useForm, usePage } from '@inertiajs/vue3';
import { computed, onMounted, ref } from 'vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import InputError from '@/components/InputError.vue';

interface OnboardingDocument {
    key: string;
    label: string;
    required: boolean;
}

interface TenantSummary {
    id: number;
    name: string;
}

const props = defineProps<{
    tenant: TenantSummary;
    documents: OnboardingDocument[];
    turnstile: { site_key: string };
}>();

const page = usePage();
const errors = computed(
    () => (page.props.errors ?? {}) as Record<string, string>,
);

const details = ref({
    name: '',
    legal_name: '',
    business_type: '',
    registration_number: '',
    tax_number: '',
    address: '',
    city: '',
    state: '',
    country: '',
    postal_code: '',
    phone: '',
    email: '',
    website: '',
    business_description: '',
    years_in_operation: null as number | null,
    room_count_estimate: null as number | null,
});

const selectedDocuments = ref<Record<string, File | null>>({});
const turnstileToken = ref('');
const turnstileSiteKey = ref(props.turnstile.site_key ?? '');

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

    turnstile.render('turnstile-widget', {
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
        document.getElementById('turnstile-widget') === null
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

function onDocumentChange(key: string, event: Event): void {
    const input = event.target as HTMLInputElement;
    selectedDocuments.value[key] = input.files?.[0] ?? null;
}

const submitForm = useForm({
    details: {
        name: '',
        legal_name: '',
        business_type: '',
        registration_number: '',
        tax_number: '',
        address: '',
        city: '',
        state: '',
        country: '',
        postal_code: '',
        phone: '',
        email: '',
        website: '',
        business_description: '',
        years_in_operation: null as number | null,
        room_count_estimate: null as number | null,
    },
    documents: [] as File[],
    turnstile_token: '',
});

function submit(): void {
    if (turnstileToken.value === '') {
        return;
    }

    submitForm.details = details.value;
    submitForm.documents = Object.values(selectedDocuments.value).filter(
        (file): file is File => file instanceof File,
    );
    submitForm.turnstile_token = turnstileToken.value;

    submitForm.post('/onboarding');
}

onMounted(loadTurnstile);
</script>

<template>
    <Head :title="`Onboarding — ${props.tenant.name}`" />

    <div class="space-y-6 p-6">
        <div>
            <h1 class="text-2xl font-semibold">Onboarding</h1>
            <p class="text-muted-foreground mt-1 text-sm">
                Submit your property details and supporting documents for review
                by the platform owner.
            </p>
        </div>

        <section v-if="turnstileSiteKey !== ''" class="rounded-lg border p-4">
            <h2 class="text-lg font-semibold">Human verification</h2>
            <div class="mt-4">
                <div id="turnstile-widget" class="inline-block"></div>
            </div>
            <p
                v-if="errors.turnstile_token"
                class="text-destructive mt-3 text-sm"
            >
                {{ errors.turnstile_token }}
            </p>
        </section>

        <form class="space-y-6" @submit.prevent="submit">
            <section class="rounded-lg border p-4">
                <h2 class="text-lg font-semibold">Property details</h2>
                <div class="mt-4 grid gap-4 sm:grid-cols-2">
                    <div class="grid gap-2">
                        <Label for="details-name">Property name</Label>
                        <Input
                            id="details-name"
                            v-model="details.name"
                            type="text"
                        />
                    </div>
                    <div class="grid gap-2">
                        <Label for="details-legal-name">Legal name</Label>
                        <Input
                            id="details-legal-name"
                            v-model="details.legal_name"
                            type="text"
                        />
                    </div>
                    <div class="grid gap-2">
                        <Label for="details-business-type">Business type</Label>
                        <Input
                            id="details-business-type"
                            v-model="details.business_type"
                            type="text"
                        />
                    </div>
                    <div class="grid gap-2">
                        <Label for="details-registration-number"
                            >Registration number</Label
                        >
                        <Input
                            id="details-registration-number"
                            v-model="details.registration_number"
                            type="text"
                        />
                    </div>
                    <div class="grid gap-2">
                        <Label for="details-tax-number">Tax number</Label>
                        <Input
                            id="details-tax-number"
                            v-model="details.tax_number"
                            type="text"
                        />
                    </div>
                    <div class="grid gap-2">
                        <Label for="details-address">Registered address</Label>
                        <Input
                            id="details-address"
                            v-model="details.address"
                            type="text"
                        />
                    </div>
                    <div class="grid gap-2">
                        <Label for="details-city">City</Label>
                        <Input
                            id="details-city"
                            v-model="details.city"
                            type="text"
                        />
                    </div>
                    <div class="grid gap-2">
                        <Label for="details-state">State / province</Label>
                        <Input
                            id="details-state"
                            v-model="details.state"
                            type="text"
                        />
                    </div>
                    <div class="grid gap-2">
                        <Label for="details-country"
                            >Country (ISO 3166-1 alpha-2)</Label
                        >
                        <Input
                            id="details-country"
                            v-model="details.country"
                            type="text"
                            maxlength="2"
                        />
                    </div>
                    <div class="grid gap-2">
                        <Label for="details-postal-code">Postal code</Label>
                        <Input
                            id="details-postal-code"
                            v-model="details.postal_code"
                            type="text"
                        />
                    </div>
                    <div class="grid gap-2">
                        <Label for="details-phone">Phone</Label>
                        <Input
                            id="details-phone"
                            v-model="details.phone"
                            type="text"
                        />
                    </div>
                    <div class="grid gap-2">
                        <Label for="details-email">Business email</Label>
                        <Input
                            id="details-email"
                            v-model="details.email"
                            type="email"
                        />
                    </div>
                    <div class="grid gap-2">
                        <Label for="details-website">Website</Label>
                        <Input
                            id="details-website"
                            v-model="details.website"
                            type="url"
                        />
                    </div>
                    <div class="grid gap-2">
                        <Label for="details-years">Years in operation</Label>
                        <Input
                            id="details-years"
                            :model-value="details.years_in_operation ?? ''"
                            @update:model-value="
                                (value: string | number) =>
                                    (details.years_in_operation =
                                        value === '' ? null : Number(value))
                            "
                            type="number"
                            min="0"
                        />
                    </div>
                    <div class="grid gap-2">
                        <Label for="details-room-count"
                            >Room count estimate</Label
                        >
                        <Input
                            id="details-room-count"
                            :model-value="details.room_count_estimate ?? ''"
                            @update:model-value="
                                (value: string | number) =>
                                    (details.room_count_estimate =
                                        value === '' ? null : Number(value))
                            "
                            type="number"
                            min="0"
                        />
                    </div>
                    <div class="grid gap-2 sm:col-span-2">
                        <Label for="details-description"
                            >Business description</Label
                        >
                        <textarea
                            id="details-description"
                            v-model="details.business_description"
                            class="border-input placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-ring/50 h-24 w-full rounded-md border bg-transparent px-3 py-2 text-base shadow-xs outline-none focus-visible:ring-[3px] disabled:cursor-not-allowed disabled:opacity-50"
                        />
                    </div>
                </div>
            </section>

            <section class="rounded-lg border p-4">
                <h2 class="text-lg font-semibold">Supporting documents</h2>
                <p class="text-muted-foreground mt-1 text-sm">
                    Upload the documents required from the platform owner during
                    approval.
                </p>
                <div class="mt-4 grid gap-4">
                    <div
                        v-for="document in props.documents"
                        :key="document.key"
                        class="flex items-center justify-between gap-4 rounded-md border p-3"
                    >
                        <div>
                            <p class="text-sm font-medium">
                                {{ document.label }}
                            </p>
                            <p class="text-muted-foreground text-xs">
                                {{
                                    document.required
                                        ? 'Required'
                                        : 'Conditional'
                                }}
                            </p>
                        </div>
                        <Input
                            :id="`document-${document.key}`"
                            type="file"
                            accept="application/pdf,image/png,image/jpeg"
                            @change="onDocumentChange(document.key, $event)"
                        />
                    </div>
                </div>
            </section>

            <div class="flex items-center gap-3">
                <Button type="submit">Submit for review</Button>
                <p
                    v-if="turnstileToken === ''"
                    class="text-muted-foreground text-sm"
                >
                    Complete the human verification step before submitting.
                </p>
            </div>
        </form>
    </div>
</template>
