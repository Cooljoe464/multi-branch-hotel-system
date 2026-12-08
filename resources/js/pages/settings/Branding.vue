<script setup lang="ts">
import { Form, Head, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { Loader2, Upload, X, Image } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import Heading from '@/components/Heading.vue';
import { edit } from '@/routes/branding';

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Branding settings',
                href: edit(),
            },
        ],
    },
});

const props = defineProps<{
    availableModules?: string[];
}>();

const page = usePage();
const branding = computed(() => page.props.branding);

const currentBranch = computed(() => page.props.branch?.current);
const isPlatformOwner = computed(
    () => page.props.navigation?.is_platform_owner === true,
);

const moduleOptions = computed(
    () =>
        props.availableModules ?? [
            'spa',
            'ordering',
            'concierge',
            'loyalty',
            'wifi_upsell',
        ],
);

const appNameInput = ref(branding.value.app_name);
const primaryColorInput = ref(branding.value.primary_color ?? '#0f172a');
const secondaryColorInput = ref(branding.value.secondary_color ?? '#334155');
const accentColorInput = ref(branding.value.accent_color ?? '#0284c7');
const welcomeMessageInput = ref(branding.value.welcome_message ?? '');
const footerTextInput = ref(branding.value.footer_text ?? '');
const customCssInput = ref(branding.value.custom_css ?? '');
const enabledModulesInput = ref<string[]>(
    branding.value.enabled_modules ?? moduleOptions.value,
);

const branchPrimaryColor = ref(
    branding.value.branch_theme?.primary_color ?? '',
);
const branchSecondaryColor = ref(
    branding.value.branch_theme?.secondary_color ?? '',
);
const branchAccentColor = ref(branding.value.branch_theme?.accent_color ?? '');
const branchWelcomeMessage = ref(
    branding.value.branch_theme?.welcome_message ?? '',
);
const branchForm = useForm();
const removeLogoForm = useForm();
const brandingForm = useForm();

const logoPreview = ref<string | null>(branding.value.logo_url);
const logoFile = ref<File | null>(null);

function toggleModule(mod: string) {
    if (enabledModulesInput.value.includes(mod)) {
        enabledModulesInput.value = enabledModulesInput.value.filter(
            (m) => m !== mod,
        );
    } else {
        enabledModulesInput.value = [...enabledModulesInput.value, mod];
    }
}

function submitBranchTheme() {
    branchForm
        .transform(() => ({
            primary_color: branchPrimaryColor.value || null,
            secondary_color: branchSecondaryColor.value || null,
            accent_color: branchAccentColor.value || null,
            welcome_message: branchWelcomeMessage.value || null,
        }))
        .put('/settings/branding/branch', {
            preserveScroll: true,
        });
}

function handleFileSelect(event: Event) {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0];

    if (!file) return;

    logoFile.value = file;
    logoPreview.value = URL.createObjectURL(file);
}

function removeLogo() {
    removeLogoForm.delete('/settings/branding/logo', {
        preserveScroll: true,
        onSuccess: () => {
            logoFile.value = null;
            logoPreview.value = null;
        },
    });
}

function submit() {
    const formData = new FormData();
    formData.append('app_name', appNameInput.value);
    formData.append('primary_color', primaryColorInput.value);
    formData.append('secondary_color', secondaryColorInput.value);
    formData.append('accent_color', accentColorInput.value);
    formData.append('welcome_message', welcomeMessageInput.value);
    formData.append('footer_text', footerTextInput.value);
    formData.append('custom_css', customCssInput.value);
    enabledModulesInput.value.forEach((mod) => {
        formData.append('enabled_modules[]', mod);
    });
    formData.append('_method', 'PUT');

    if (logoFile.value) {
        formData.append('logo', logoFile.value);
    }

    brandingForm
        .transform(() => formData)
        .post('/settings/branding', {
            preserveScroll: true,
            forceFormData: true,
            onSuccess: () => {
                logoFile.value = null;
            },
        });
}
</script>

<template>
    <Head title="Branding settings" />

    <h1 class="sr-only">Branding settings</h1>

    <div class="space-y-6">
        <Heading
            variant="small"
            title="Branding"
            description="Customize your company logo and application name"
        />

        <form @submit.prevent="submit" class="space-y-8">
            <div class="grid gap-2">
                <Label for="app_name">Application Name</Label>
                <Input
                    id="app_name"
                    v-model="appNameInput"
                    class="mt-1 block w-full max-w-md"
                    required
                    placeholder="Enter application name"
                />
                <p class="text-muted-foreground text-sm">
                    This name appears in the sidebar, header, and login pages.
                </p>
            </div>

            <div class="grid gap-2">
                <Label>Company Logo</Label>
                <div class="flex items-start gap-4">
                    <div
                        class="border-muted-foreground/25 flex h-24 w-24 items-center justify-center rounded-lg border-2 border-dashed"
                    >
                        <img
                            v-if="logoPreview"
                            :src="logoPreview"
                            alt="Logo preview"
                            class="h-full w-full rounded-lg object-contain p-1"
                        />
                        <Image v-else class="text-muted-foreground size-8" />
                    </div>

                    <div class="flex flex-col gap-2">
                        <div class="flex gap-2">
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                @click="
                                    (
                                        $refs.fileInput as HTMLInputElement
                                    ).click()
                                "
                            >
                                <Upload class="mr-2 size-4" />
                                Upload Logo
                            </Button>
                            <Button
                                v-if="logoPreview"
                                type="button"
                                variant="outline"
                                size="sm"
                                @click="removeLogo"
                                :disabled="removeLogoForm.processing"
                            >
                                <X class="mr-2 size-4" />
                                Remove
                            </Button>
                        </div>
                        <p class="text-muted-foreground text-sm">
                            SVG, PNG, JPG or WebP. Max 2MB.
                        </p>
                    </div>
                </div>
                <input
                    ref="fileInput"
                    type="file"
                    accept="image/svg+xml,image/png,image/jpeg,image/webp"
                    class="hidden"
                    @change="handleFileSelect"
                />
            </div>

            <div class="grid gap-4 sm:grid-cols-3">
                <div class="grid gap-2">
                    <Label for="primary_color">Primary Color</Label>
                    <div class="flex items-center gap-2">
                        <input
                            id="primary_color"
                            v-model="primaryColorInput"
                            type="color"
                            class="h-9 w-12 cursor-pointer rounded border"
                        />
                        <Input v-model="primaryColorInput" maxlength="7" />
                    </div>
                </div>
                <div class="grid gap-2">
                    <Label for="secondary_color">Secondary Color</Label>
                    <div class="flex items-center gap-2">
                        <input
                            id="secondary_color"
                            v-model="secondaryColorInput"
                            type="color"
                            class="h-9 w-12 cursor-pointer rounded border"
                        />
                        <Input v-model="secondaryColorInput" maxlength="7" />
                    </div>
                </div>
                <div class="grid gap-2">
                    <Label for="accent_color">Accent Color</Label>
                    <div class="flex items-center gap-2">
                        <input
                            id="accent_color"
                            v-model="accentColorInput"
                            type="color"
                            class="h-9 w-12 cursor-pointer rounded border"
                        />
                        <Input v-model="accentColorInput" maxlength="7" />
                    </div>
                </div>
            </div>

            <div class="grid gap-2">
                <Label for="welcome_message">Welcome Message</Label>
                <Input
                    id="welcome_message"
                    v-model="welcomeMessageInput"
                    class="max-w-xl"
                    placeholder="Welcome to our hotel"
                />
            </div>

            <div class="grid gap-2">
                <Label for="footer_text">Footer Text</Label>
                <Input
                    id="footer_text"
                    v-model="footerTextInput"
                    class="max-w-xl"
                    placeholder="© 2026 Hotel Group"
                />
            </div>

            <div class="grid gap-2">
                <Label>Enabled Guest Modules</Label>
                <div class="flex flex-wrap gap-3">
                    <label
                        v-for="mod in moduleOptions"
                        :key="mod"
                        class="flex cursor-pointer items-center gap-2 rounded-md border px-3 py-1.5 text-sm capitalize"
                    >
                        <input
                            type="checkbox"
                            :checked="enabledModulesInput.includes(mod)"
                            @change="toggleModule(mod)"
                        />
                        {{ mod.replace('_', ' ') }}
                    </label>
                </div>
            </div>

            <div class="grid gap-2">
                <Label for="custom_css">Custom CSS</Label>
                <textarea
                    id="custom_css"
                    v-model="customCssInput"
                    rows="3"
                    class="border-input bg-background w-full max-w-xl rounded-md border px-3 py-2 font-mono text-sm"
                    placeholder=":root { --radius: 0.75rem; }"
                />
            </div>

            <div class="flex items-center gap-4">
                <Button type="submit" :disabled="brandingForm.processing">
                    <Loader2
                        v-if="brandingForm.processing"
                        class="mr-2 size-4 animate-spin"
                    />
                    Save
                </Button>
            </div>
        </form>

        <div v-if="currentBranch && !isPlatformOwner" class="border-t pt-8">
            <Heading
                variant="small"
                :title="`Branch Theme Override (${currentBranch.name})`"
                description="Optionally override platform colors or welcome copy for this branch"
            />

            <form @submit.prevent="submitBranchTheme" class="mt-4 space-y-6">
                <div class="grid gap-4 sm:grid-cols-3">
                    <div class="grid gap-2">
                        <Label for="branch_primary_color">Primary Color</Label>
                        <Input
                            id="branch_primary_color"
                            v-model="branchPrimaryColor"
                            maxlength="7"
                            placeholder="#0f172a"
                        />
                    </div>
                    <div class="grid gap-2">
                        <Label for="branch_secondary_color"
                            >Secondary Color</Label
                        >
                        <Input
                            id="branch_secondary_color"
                            v-model="branchSecondaryColor"
                            maxlength="7"
                            placeholder="#334155"
                        />
                    </div>
                    <div class="grid gap-2">
                        <Label for="branch_accent_color">Accent Color</Label>
                        <Input
                            id="branch_accent_color"
                            v-model="branchAccentColor"
                            maxlength="7"
                            placeholder="#0284c7"
                        />
                    </div>
                </div>

                <div class="grid gap-2">
                    <Label for="branch_welcome_message"
                        >Branch Welcome Message</Label
                    >
                    <Input
                        id="branch_welcome_message"
                        v-model="branchWelcomeMessage"
                        class="max-w-xl"
                        placeholder="Leave blank to inherit platform welcome message"
                    />
                </div>

                <Button
                    type="submit"
                    variant="outline"
                    :disabled="branchForm.processing"
                >
                    <Loader2
                        v-if="branchForm.processing"
                        class="mr-2 size-4 animate-spin"
                    />
                    Save Branch Override
                </Button>
            </form>
        </div>
    </div>
</template>
