<script setup lang="ts">
import { Head, useForm, usePage } from '@inertiajs/vue3';
import { computed, onMounted, ref } from 'vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import InputError from '@/components/InputError.vue';

interface OnboardingStatus {
    token: string;
    email: string;
    status: string;
    expires_at: string | null;
    submitted_at: string | null;
    decision_note: string | null;
}

const props = defineProps<{
    token?: string;
    application: OnboardingStatus | null;
    error?: string | null;
    turnstile?: { site_key?: string };
    documents?: Array<{ key: string; label: string; required: boolean }>;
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
    timezone: '',
    currency_code: '',
    currency_symbol: '',
    tax_rate: '',
    tax_label: '',
    locale: 'en',
});

const selectedDocuments = ref<Record<string, File | null>>({});

const turnstileToken = ref('');
const turnstileSiteKey = ref('');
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
        timezone: '',
        currency_code: '',
        currency_symbol: '',
        tax_rate: '',
        tax_label: '',
        locale: 'en',
    },
    documents: {} as Record<string, File>,
    turnstile_token: '',
});

const turnstile = (
    window as unknown as {
        turnstile?: {
            render: (id: string, options: Record<string, unknown>) => string;
            remove: (id: string) => void;
        };
    }
).turnstile;

function turnstileRender(): void {
    if (turnstileSiteKey.value === '' || turnstile === undefined) {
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

    if (turnstile) {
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
    const file = input.files?.[0] ?? null;

    selectedDocuments.value = { ...selectedDocuments.value, [key]: file };
}

function submit(): void {
    if (turnstileToken.value === '') {
        return;
    }

    const documents: Record<string, File> = {};

    for (const [key, file] of Object.entries(selectedDocuments.value)) {
        if (file instanceof File) {
            documents[key] = file;
        }
    }

    submitForm.details = details.value;
    submitForm.documents = documents;
    submitForm.turnstile_token = turnstileToken.value;

    submitForm.post(`/onboarding/apply/${props.token}`);
}

const isInvited = computed(
    (): boolean => props.application?.status === 'invited',
);

const requiredDocuments = computed(() =>
    (props.documents ?? []).filter((document) => document.required),
);
const optionalDocuments = computed(() =>
    (props.documents ?? []).filter((document) => !document.required),
);

onMounted(() => {
    turnstileSiteKey.value = props.turnstile?.site_key ?? '';

    if (!isInvited.value) {
        return;
    }

    loadTurnstile();
});
</script>

<template>
    <Head title="Onboarding" />

    <div class="mx-auto flex max-w-2xl flex-col gap-6 p-6">
        <div v-if="error">
            <div
                class="border-destructive/40 bg-destructive/10 text-destructive rounded-lg border p-4 text-sm"
            >
                {{ error }}
            </div>
        </div>

        <template v-if="application && isInvited">
            <div class="text-muted-foreground text-sm">
                We received your request for
                <span class="text-foreground font-medium">{{
                    application.email
                }}</span
                >. Complete the property details and upload the required
                documents to send the secure onboarding link.
            </div>

            <form class="flex flex-col gap-6" @submit.prevent="submit">
                <div class="grid gap-6 sm:grid-cols-2">
                    <div class="grid gap-2">
                        <Label for="name">Contact name</Label>
                        <Input
                            id="name"
                            v-model="details.name"
                            type="text"
                            name="name"
                            required
                        />
                    </div>
                    <div class="grid gap-2">
                        <Label for="legal_name">Legal name</Label>
                        <Input
                            id="legal_name"
                            v-model="details.legal_name"
                            type="text"
                            name="legal_name"
                            required
                        />
                    </div>
                    <div class="grid gap-2">
                        <Label for="business_type">Business type</Label>
                        <Input
                            id="business_type"
                            v-model="details.business_type"
                            type="text"
                            name="business_type"
                            required
                        />
                    </div>
                    <div class="grid gap-2">
                        <Label for="country"
                            >Country (ISO 3166-1 alpha-2)</Label
                        >
                        <Input
                            id="country"
                            v-model="details.country"
                            type="text"
                            name="country"
                            required
                            maxlength="2"
                        />
                    </div>
                    <div class="grid gap-2">
                        <Label for="address">Street address</Label>
                        <Input
                            id="address"
                            v-model="details.address"
                            type="text"
                            name="address"
                            required
                        />
                    </div>
                    <div class="grid gap-2">
                        <Label for="city">City</Label>
                        <Input
                            id="city"
                            v-model="details.city"
                            type="text"
                            name="city"
                            required
                        />
                    </div>
                    <div class="grid gap-2">
                        <Label for="state">State / Region</Label>
                        <Input
                            id="state"
                            v-model="details.state"
                            type="text"
                            name="state"
                        />
                    </div>
                    <div class="grid gap-2">
                        <Label for="timezone">Timezone</Label>
                        <Input
                            id="timezone"
                            v-model="details.timezone"
                            type="text"
                            name="timezone"
                            required
                        />
                    </div>
                    <div class="grid gap-2">
                        <Label for="currency_code">Currency (ISO 4217)</Label>
                        <Input
                            id="currency_code"
                            v-model="details.currency_code"
                            type="text"
                            name="currency_code"
                            required
                            maxlength="3"
                        />
                    </div>
                    <div class="grid gap-2">
                        <Label for="currency_symbol">Currency symbol</Label>
                        <Input
                            id="currency_symbol"
                            v-model="details.currency_symbol"
                            type="text"
                            name="currency_symbol"
                            required
                        />
                    </div>
                    <div class="grid gap-2">
                        <Label for="tax_rate">Tax rate (%)</Label>
                        <Input
                            id="tax_rate"
                            v-model="details.tax_rate"
                            type="number"
                            name="tax_rate"
                            required
                            min="0"
                            max="100"
                            step="0.01"
                        />
                    </div>
                    <div class="grid gap-2">
                        <Label for="tax_label">Tax label</Label>
                        <Input
                            id="tax_label"
                            v-model="details.tax_label"
                            type="text"
                            name="tax_label"
                            required
                        />
                    </div>
                    <div class="grid gap-2">
                        <Label for="locale">Locale</Label>
                        <Input
                            id="locale"
                            v-model="details.locale"
                            type="text"
                            name="locale"
                            required
                        />
                    </div>
                </div>

                <div class="grid gap-4">
                    <p class="text-muted-foreground text-sm">
                        The following documents are required before your
                        application can be approved: incorporation certificate,
                        tax identification certificate, proof of address,
                        signatory government ID and bank verification / payout
                        letter.
                    </p>
                    <div
                        v-for="doc in requiredDocuments"
                        :key="doc.key"
                        class="grid gap-2"
                    >
                        <Label :for="doc.key"> {{ doc.label }} </Label>
                        <Input
                            :id="doc.key"
                            type="file"
                            :name="'documents[' + doc.key + ']'"
                            @change="onDocumentChange(doc.key, $event)"
                        />
                    </div>
                    <div
                        v-for="doc in optionalDocuments"
                        :key="doc.key"
                        class="grid gap-2"
                    >
                        <Label :for="doc.key"> {{ doc.label }} </Label>
                        <Input
                            :id="doc.key"
                            type="file"
                            :name="'documents[' + doc.key + ']'"
                            @change="onDocumentChange(doc.key, $event)"
                        />
                    </div>
                </div>

                <div class="grid gap-2">
                    <Label>Human verification</Label>
                    <div id="turnstile-widget" class="h-64" />
                    <InputError :message="errors.turnstile_token" />
                </div>

                <Button type="submit" :disabled="submitForm.processing"
                    >Submit onboarding details</Button
                >
            </form>
        </template>

        <template v-else>
            <div class="rounded-lg border p-4">
                <h2 class="text-lg font-semibold capitalize">
                    {{ application?.status }}
                </h2>
                <p class="text-muted-foreground mt-2 text-sm">
                    <template v-if="application?.status === 'submitted'">
                        Your onboarding application has been submitted and is
                        awaiting platform review.
                    </template>
                    <template v-else-if="application?.status === 'approved'">
                        Your onboarding application was approved. Property
                        provisioning has started.
                    </template>
                    <template v-else-if="application?.status === 'rejected'">
                        Your onboarding application was rejected.
                        {{ application.decision_note }}
                    </template>
                    <template v-else-if="application?.status === 'expired'">
                        This onboarding link has expired. Please request a new
                        one.
                    </template>
                </p>
                <p
                    v-if="application?.expires_at"
                    class="text-muted-foreground mt-2 text-sm"
                >
                    Expires on
                    {{ new Date(application.expires_at).toLocaleDateString() }}
                </p>
            </div>
        </template>
    </div>
</template>
