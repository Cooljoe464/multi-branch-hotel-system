<script setup lang="ts">
import { Check } from '@lucide/vue';
import DeepDiveVisual from './DeepDiveVisual.vue';

defineProps<{
    item: {
        eyebrow: string;
        title: string;
        copy: string;
        points: string[];
        visual: string;
    };
    index: number;
}>();
</script>

<template>
    <div
        class="grid items-center gap-10 lg:grid-cols-2 lg:gap-16"
        :class="index % 2 === 1 ? 'lg:[&>*:first-child]:order-2' : ''"
    >
        <div>
            <p
                class="text-brass text-xs font-semibold tracking-[0.18em] uppercase"
            >
                {{ item.eyebrow }}
            </p>
            <h3
                class="font-display text-ink mt-3 text-3xl leading-[1.1] tracking-tight sm:text-4xl"
            >
                {{ item.title }}
            </h3>
            <p class="text-ink-soft mt-4 text-base leading-relaxed">
                {{ item.copy }}
            </p>
            <ul class="mt-6 space-y-2.5">
                <li
                    v-for="point in item.points"
                    :key="point"
                    class="text-ink-soft flex items-start gap-2.5 text-sm"
                >
                    <span
                        class="bg-palm/10 text-palm mt-0.5 flex size-4 shrink-0 items-center justify-center rounded-full"
                    >
                        <Check class="size-3" />
                    </span>
                    {{ point }}
                </li>
            </ul>
        </div>

        <DeepDiveVisual :variant="item.visual" />
    </div>
</template>
