<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { ShieldAlert } from '@lucide/vue';
import { computed } from 'vue';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';

const props = withDefaults(
    defineProps<{
        action?: string;
    }>(),
    {
        action: 'Protected actions on this page',
    },
);

const page = usePage();
const showBanner = computed(() => {
    const auth = page.props.auth as { mfa_confirmed?: boolean } | undefined;
    return auth?.mfa_confirmed === false;
});
</script>

<template>
    <Alert
        v-if="showBanner"
        class="border-amber-500/40 bg-amber-500/10 text-amber-950 dark:text-amber-100 [&>svg]:text-amber-600 dark:[&>svg]:text-amber-400"
    >
        <ShieldAlert class="h-4 w-4" />
        <AlertTitle>Two-Factor Authentication (2FA) Required</AlertTitle>
        <AlertDescription
            class="flex flex-wrap items-center justify-between gap-2"
        >
            <span>
                {{ props.action }} require a confirmed 2FA authenticator or
                passkey. Submitting without 2FA will redirect you to Security
                Settings.
            </span>
            <Link
                href="/settings/security"
                class="font-medium underline underline-offset-4 hover:opacity-80"
            >
                Enable 2FA in Security Settings →
            </Link>
        </AlertDescription>
    </Alert>
</template>
