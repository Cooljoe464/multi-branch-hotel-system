<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import { Image, Loader2, Upload, X } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import Heading from '@/components/Heading.vue';
import { edit } from '@/routes/marketing-settings';

type Settings = {
    tagline: string | null;
    sales_email: string | null;
    sales_phone: string | null;
    whatsapp_number: string | null;
    demo_notification_email: string | null;
    support_hours: string | null;
    legal_entity_name: string | null;
    office_address: string | null;
    social_links: Record<string, string>;
    ga4_measurement_id: string | null;
    annual_discount_percent: number;
    wordmark_light_url: string | null;
    wordmark_dark_url: string | null;
    og_image_url: string | null;
};

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Marketing site',
                href: edit(),
            },
        ],
    },
});

const props = defineProps<{ settings: Settings }>();

const form = useForm({
    tagline: props.settings.tagline ?? '',
    sales_email: props.settings.sales_email ?? '',
    sales_phone: props.settings.sales_phone ?? '',
    whatsapp_number: props.settings.whatsapp_number ?? '',
    demo_notification_email: props.settings.demo_notification_email ?? '',
    support_hours: props.settings.support_hours ?? '',
    legal_entity_name: props.settings.legal_entity_name ?? '',
    office_address: props.settings.office_address ?? '',
    facebook: props.settings.social_links?.facebook ?? '',
    instagram: props.settings.social_links?.instagram ?? '',
    linkedin: props.settings.social_links?.linkedin ?? '',
    x: props.settings.social_links?.x ?? '',
    ga4_measurement_id: props.settings.ga4_measurement_id ?? '',
    annual_discount_percent: props.settings.annual_discount_percent,
});

const wordmarkLight = ref<string | null>(props.settings.wordmark_light_url);
const wordmarkDark = ref<string | null>(props.settings.wordmark_dark_url);
const ogImage = ref<string | null>(props.settings.og_image_url);

const wordmarkLightFile = ref<File | null>(null);
const wordmarkDarkFile = ref<File | null>(null);
const ogImageFile = ref<File | null>(null);

const removeAssetForm = useForm();

function selectFile(event: Event, target: 'light' | 'dark' | 'og'): void {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0];

    if (!file) {
        return;
    }

    const preview = URL.createObjectURL(file);

    if (target === 'light') {
        wordmarkLightFile.value = file;
        wordmarkLight.value = preview;
    } else if (target === 'dark') {
        wordmarkDarkFile.value = file;
        wordmarkDark.value = preview;
    } else {
        ogImageFile.value = file;
        ogImage.value = preview;
    }
}

function removeAsset(kind: 'light' | 'dark' | 'og'): void {
    const url =
        kind === 'light'
            ? '/settings/marketing/wordmark/light'
            : kind === 'dark'
              ? '/settings/marketing/wordmark/dark'
              : '/settings/marketing/og-image';

    removeAssetForm.delete(url, {
        preserveScroll: true,
        onSuccess: () => {
            if (kind === 'light') {
                wordmarkLight.value = null;
                wordmarkLightFile.value = null;
            } else if (kind === 'dark') {
                wordmarkDark.value = null;
                wordmarkDarkFile.value = null;
            } else {
                ogImage.value = null;
                ogImageFile.value = null;
            }
        },
    });
}

function submit(): void {
    form.transform((data) => {
        const formData = new FormData();
        formData.append('_method', 'PUT');

        Object.entries(data).forEach(([key, value]) => {
            if (['facebook', 'instagram', 'linkedin', 'x'].includes(key)) {
                return;
            }

            formData.append(key, String(value ?? ''));
        });

        formData.append('social_links[facebook]', data.facebook);
        formData.append('social_links[instagram]', data.instagram);
        formData.append('social_links[linkedin]', data.linkedin);
        formData.append('social_links[x]', data.x);

        if (wordmarkLightFile.value) {
            formData.append('wordmark_light', wordmarkLightFile.value);
        }

        if (wordmarkDarkFile.value) {
            formData.append('wordmark_dark', wordmarkDarkFile.value);
        }

        if (ogImageFile.value) {
            formData.append('og_image', ogImageFile.value);
        }

        return formData;
    });

    form.post('/settings/marketing', {
        preserveScroll: true,
        onSuccess: () => {
            wordmarkLightFile.value = null;
            wordmarkDarkFile.value = null;
            ogImageFile.value = null;
        },
    });
}

function fileInput(id: string): HTMLInputElement | null {
    return document.getElementById(id) as HTMLInputElement | null;
}
</script>

<template>
    <Head title="Marketing site settings" />

    <h1 class="sr-only">Marketing site settings</h1>

    <div class="space-y-6">
        <Heading
            variant="small"
            title="Marketing site"
            description="Manage the public website's wordmark, contact details and analytics."
        />

        <form class="space-y-10" @submit.prevent="submit">
            <section class="space-y-4">
                <div>
                    <h2 class="text-sm font-semibold">Identity</h2>
                    <p class="text-muted-foreground text-sm">
                        Used across the public site header, footer and social
                        previews.
                    </p>
                </div>

                <div class="grid gap-2">
                    <Label for="tagline">Tagline</Label>
                    <Input
                        id="tagline"
                        v-model="form.tagline"
                        maxlength="160"
                        placeholder="The operating system for multi-property hospitality."
                    />
                </div>

                <div class="grid gap-6 sm:grid-cols-2">
                    <div class="grid gap-2">
                        <Label>Wordmark — light backgrounds</Label>
                        <div class="flex items-start gap-4">
                            <div
                                class="border-muted-foreground/25 flex h-20 w-40 items-center justify-center rounded-lg border-2 border-dashed bg-white p-2"
                            >
                                <img
                                    v-if="wordmarkLight"
                                    :src="wordmarkLight"
                                    alt="Light wordmark preview"
                                    class="max-h-full max-w-full object-contain"
                                />
                                <Image
                                    v-else
                                    class="text-muted-foreground size-6"
                                />
                            </div>
                            <div class="flex flex-col gap-2">
                                <div class="flex gap-2">
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        @click="
                                            fileInput(
                                                'wordmark-light-input',
                                            )?.click()
                                        "
                                    >
                                        <Upload class="mr-2 size-4" /> Upload
                                    </Button>
                                    <Button
                                        v-if="wordmarkLight"
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        :disabled="removeAssetForm.processing"
                                        @click="removeAsset('light')"
                                    >
                                        <X class="mr-2 size-4" /> Remove
                                    </Button>
                                </div>
                                <p class="text-muted-foreground text-xs">
                                    SVG, PNG or WebP. Max 2MB.
                                </p>
                            </div>
                        </div>
                        <input
                            id="wordmark-light-input"
                            type="file"
                            accept="image/svg+xml,image/png,image/webp"
                            class="hidden"
                            @change="selectFile($event, 'light')"
                        />
                    </div>

                    <div class="grid gap-2">
                        <Label>Wordmark — dark backgrounds</Label>
                        <div class="flex items-start gap-4">
                            <div
                                class="border-muted-foreground/25 flex h-20 w-40 items-center justify-center rounded-lg border-2 border-dashed bg-neutral-900 p-2"
                            >
                                <img
                                    v-if="wordmarkDark"
                                    :src="wordmarkDark"
                                    alt="Dark wordmark preview"
                                    class="max-h-full max-w-full object-contain"
                                />
                                <Image v-else class="size-6 text-neutral-400" />
                            </div>
                            <div class="flex flex-col gap-2">
                                <div class="flex gap-2">
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        @click="
                                            fileInput(
                                                'wordmark-dark-input',
                                            )?.click()
                                        "
                                    >
                                        <Upload class="mr-2 size-4" /> Upload
                                    </Button>
                                    <Button
                                        v-if="wordmarkDark"
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        :disabled="removeAssetForm.processing"
                                        @click="removeAsset('dark')"
                                    >
                                        <X class="mr-2 size-4" /> Remove
                                    </Button>
                                </div>
                                <p class="text-muted-foreground text-xs">
                                    Falls back to the light wordmark.
                                </p>
                            </div>
                        </div>
                        <input
                            id="wordmark-dark-input"
                            type="file"
                            accept="image/svg+xml,image/png,image/webp"
                            class="hidden"
                            @change="selectFile($event, 'dark')"
                        />
                    </div>
                </div>

                <div class="grid gap-2">
                    <Label>Social preview image</Label>
                    <div class="flex items-start gap-4">
                        <div
                            class="border-muted-foreground/25 flex h-20 w-36 items-center justify-center overflow-hidden rounded-lg border-2 border-dashed"
                        >
                            <img
                                v-if="ogImage"
                                :src="ogImage"
                                alt="Social image preview"
                                class="h-full w-full object-cover"
                            />
                            <Image
                                v-else
                                class="text-muted-foreground size-6"
                            />
                        </div>
                        <div class="flex flex-col gap-2">
                            <div class="flex gap-2">
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    @click="fileInput('og-input')?.click()"
                                >
                                    <Upload class="mr-2 size-4" /> Upload
                                </Button>
                                <Button
                                    v-if="ogImage"
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    :disabled="removeAssetForm.processing"
                                    @click="removeAsset('og')"
                                >
                                    <X class="mr-2 size-4" /> Remove
                                </Button>
                            </div>
                            <p class="text-muted-foreground text-xs">
                                1200×630 recommended. JPG, PNG or WebP. Max 4MB.
                            </p>
                        </div>
                    </div>
                    <input
                        id="og-input"
                        type="file"
                        accept="image/jpeg,image/png,image/webp"
                        class="hidden"
                        @change="selectFile($event, 'og')"
                    />
                </div>
            </section>

            <section class="space-y-4">
                <div>
                    <h2 class="text-sm font-semibold">Sales contact</h2>
                    <p class="text-muted-foreground text-sm">
                        Shown on the public site and used for demo
                        notifications.
                    </p>
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="grid gap-2">
                        <Label for="sales_email">Sales email</Label>
                        <Input
                            id="sales_email"
                            v-model="form.sales_email"
                            type="email"
                            placeholder="sales@hospitalityos.ng"
                        />
                    </div>
                    <div class="grid gap-2">
                        <Label for="sales_phone">Sales phone</Label>
                        <Input
                            id="sales_phone"
                            v-model="form.sales_phone"
                            placeholder="+234 800 000 0000"
                        />
                    </div>
                    <div class="grid gap-2">
                        <Label for="whatsapp_number">WhatsApp number</Label>
                        <Input
                            id="whatsapp_number"
                            v-model="form.whatsapp_number"
                            placeholder="+234 800 000 0000"
                        />
                    </div>
                    <div class="grid gap-2">
                        <Label for="demo_notification_email">
                            Demo notification email
                        </Label>
                        <Input
                            id="demo_notification_email"
                            v-model="form.demo_notification_email"
                            type="email"
                            placeholder="leads@hospitalityos.ng"
                        />
                    </div>
                    <div class="grid gap-2">
                        <Label for="support_hours">Sales support hours</Label>
                        <Input
                            id="support_hours"
                            v-model="form.support_hours"
                            placeholder="Monday to Saturday, 8am – 8pm WAT"
                        />
                    </div>
                    <div class="grid gap-2">
                        <Label for="legal_entity_name">Legal entity name</Label>
                        <Input
                            id="legal_entity_name"
                            v-model="form.legal_entity_name"
                            placeholder="HospitalityOS Limited"
                        />
                    </div>
                    <div class="grid gap-2 sm:col-span-2">
                        <Label for="office_address">Office address</Label>
                        <Input
                            id="office_address"
                            v-model="form.office_address"
                            placeholder="12 Marina Road, Lagos Island, Lagos"
                        />
                    </div>
                </div>
            </section>

            <section class="space-y-4">
                <div>
                    <h2 class="text-sm font-semibold">Social links</h2>
                    <p class="text-muted-foreground text-sm">
                        Optional. Blank links are hidden on the public site.
                    </p>
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="grid gap-2">
                        <Label for="facebook">Facebook</Label>
                        <Input
                            id="facebook"
                            v-model="form.facebook"
                            placeholder="https://facebook.com/…"
                        />
                    </div>
                    <div class="grid gap-2">
                        <Label for="instagram">Instagram</Label>
                        <Input
                            id="instagram"
                            v-model="form.instagram"
                            placeholder="https://instagram.com/…"
                        />
                    </div>
                    <div class="grid gap-2">
                        <Label for="linkedin">LinkedIn</Label>
                        <Input
                            id="linkedin"
                            v-model="form.linkedin"
                            placeholder="https://linkedin.com/company/…"
                        />
                    </div>
                    <div class="grid gap-2">
                        <Label for="x">X</Label>
                        <Input
                            id="x"
                            v-model="form.x"
                            placeholder="https://x.com/…"
                        />
                    </div>
                </div>
            </section>

            <section class="space-y-4">
                <div>
                    <h2 class="text-sm font-semibold">Analytics & billing</h2>
                    <p class="text-muted-foreground text-sm">
                        Analytics loads only after a visitor consents.
                    </p>
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="grid gap-2">
                        <Label for="ga4_measurement_id"
                            >GA4 measurement ID</Label
                        >
                        <Input
                            id="ga4_measurement_id"
                            v-model="form.ga4_measurement_id"
                            placeholder="G-XXXXXXXXXX"
                        />
                    </div>
                    <div class="grid gap-2">
                        <Label for="annual_discount_percent">
                            Annual discount (%)
                        </Label>
                        <Input
                            id="annual_discount_percent"
                            v-model.number="form.annual_discount_percent"
                            type="number"
                            min="0"
                            max="50"
                        />
                        <p class="text-muted-foreground text-xs">
                            Applied to 12× the monthly price for display on the
                            pricing page.
                        </p>
                    </div>
                </div>
            </section>

            <div class="flex items-center gap-4">
                <Button type="submit" :disabled="form.processing">
                    <Loader2
                        v-if="form.processing"
                        class="mr-2 size-4 animate-spin"
                    />
                    Save marketing settings
                </Button>
            </div>
        </form>
    </div>
</template>
