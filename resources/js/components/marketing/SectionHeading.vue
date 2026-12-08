<script setup lang="ts">
withDefaults(
    defineProps<{
        eyebrow?: string;
        title: string;
        copy?: string;
        align?: 'left' | 'center';
    }>(),
    { align: 'left' },
);
</script>

<template>
    <div
        :class="
            align === 'center' ? 'mx-auto max-w-2xl text-center' : 'max-w-2xl'
        "
    >
        <p
            v-if="eyebrow"
            class="text-brass text-xs font-semibold tracking-[0.18em] uppercase"
        >
            {{ eyebrow }}
        </p>
        <h2
            class="font-display text-ink mt-3 text-3xl leading-[1.1] tracking-tight sm:text-4xl lg:text-[2.75rem]"
        >
            {{ title }}
        </h2>
        <p v-if="copy" class="text-ink-soft mt-4 text-base leading-relaxed">
            {{ copy }}
        </p>
    </div>
</template>
