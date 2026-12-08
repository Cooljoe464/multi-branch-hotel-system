<script setup lang="ts">
import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';

type Brand = {
    name: string;
    wordmark_light_url: string | null;
    wordmark_dark_url: string | null;
};

const brand = computed(
    () => (usePage().props.marketing as { brand?: Brand } | undefined)?.brand,
);

const name = computed(() => brand.value?.name ?? 'HospitalityOS');

const word = computed(() =>
    name.value.endsWith('OS') ? name.value.slice(0, -2) : name.value,
);

const suffix = computed(() => (name.value.endsWith('OS') ? 'OS' : ''));
</script>

<template>
    <span class="inline-flex items-center gap-2.5">
        <template v-if="brand?.wordmark_light_url || brand?.wordmark_dark_url">
            <img
                v-if="brand?.wordmark_light_url"
                :src="brand.wordmark_light_url"
                :alt="name"
                class="h-8 w-auto dark:hidden"
            />
            <img
                v-if="brand?.wordmark_dark_url"
                :src="brand.wordmark_dark_url"
                :alt="name"
                class="hidden h-8 w-auto dark:block"
            />
            <img
                v-else-if="brand?.wordmark_light_url"
                :src="brand.wordmark_light_url"
                :alt="name"
                class="hidden h-8 w-auto dark:block"
            />
        </template>
        <template v-else>
            <svg
                class="text-ink size-8"
                viewBox="0 0 40 40"
                fill="none"
                aria-hidden="true"
            >
                <rect
                    x="4"
                    y="7"
                    width="7"
                    height="27"
                    rx="2.5"
                    fill="currentColor"
                />
                <rect
                    x="29"
                    y="3"
                    width="7"
                    height="31"
                    rx="2.5"
                    fill="currentColor"
                />
                <rect
                    x="11"
                    y="17"
                    width="18"
                    height="6"
                    rx="2"
                    fill="currentColor"
                />
                <circle cx="32.5" cy="35.5" r="2.5" fill="var(--m-brass)" />
            </svg>
            <span
                class="font-display text-ink text-[1.45rem] leading-none tracking-tight"
            >
                {{ word }}<span class="text-brass">{{ suffix }}</span>
            </span>
        </template>
    </span>
</template>
