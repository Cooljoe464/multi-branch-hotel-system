<script setup lang="ts">
import { Head, useForm, usePage } from '@inertiajs/vue3';
import { computed, onMounted, ref } from 'vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import InputError from '@/components/InputError.vue';

const page = usePage();
const errors = computed(
    () => (page.props.errors ?? {}) as Record<string, string>,
);

const email = ref('');
const turnstileToken = ref('');
const turnstileSiteKey = ref(
    (page.props.turnstile as { site_key?: string } | undefined)?.site_key ?? '',
);
const applyForm = useForm({
    email: '',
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

function submit(): void {
    if (turnstileToken.value === '') {
        return;
    }

    applyForm.email = email.value;
    applyForm.turnstile_token = turnstileToken.value;

    applyForm.post('/onboarding/apply');
}

onMounted(() => {
    loadTurnstile();
});
</script>

<template>
    <Head title="Request onboarding" />

    <div class="mx-auto flex max-w-xl flex-col gap-6 p-6">
        <div>
            <h1 class="text-2xl font-semibold">Request access</h1>
            <p class="text-muted-foreground mt-1 text-sm">
                Tell us about your property and we will send you a secure
                onboarding link.
            </p>
        </div>

        <form class="flex flex-col gap-6" @submit.prevent="submit">
            <div class="grid gap-2">
                <Label for="email">Work email</Label>
                <Input
                    id="email"
                    v-model="email"
                    type="email"
                    name="email"
                    required
                    autocomplete="email"
                />
                <InputError :message="errors.email" />
            </div>

            <div class="grid gap-2">
                <Label>Human verification</Label>
                <div id="turnstile-widget" class="h-64" />
                <InputError :message="errors.turnstile_token" />
            </div>

            <Button type="submit" :disabled="applyForm.processing"
                >Send onboarding link</Button
            >
        </form>
    </div>
</template>
