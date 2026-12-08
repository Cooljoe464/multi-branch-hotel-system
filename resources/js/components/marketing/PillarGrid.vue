<script setup lang="ts">
import { Check } from '@lucide/vue';
import MarketingIcon from './MarketingIcon.vue';

defineProps<{
    pillars: {
        icon: string;
        title: string;
        copy: string;
        points: string[];
    }[];
}>();
</script>

<template>
    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <article
            v-for="pillar in pillars"
            :key="pillar.title"
            class="group border-line bg-surface hover:border-brass/60 rounded-xl border p-5 transition duration-200 hover:shadow-[0_18px_40px_-30px_rgba(15,26,23,0.4)]"
        >
            <div
                class="bg-brass-soft text-brass group-hover:bg-brass flex size-10 items-center justify-center rounded-lg transition group-hover:text-white"
            >
                <MarketingIcon :name="pillar.icon" class="size-5" />
            </div>
            <h3 class="text-ink mt-4 text-base font-semibold">
                {{ pillar.title }}
            </h3>
            <p class="text-ink-soft mt-2 text-sm leading-relaxed">
                {{ pillar.copy }}
            </p>
            <ul class="border-line mt-4 space-y-1.5 border-t pt-4">
                <li
                    v-for="point in pillar.points"
                    :key="point"
                    class="text-ink-soft flex items-start gap-2 text-xs"
                >
                    <Check class="text-palm mt-0.5 size-3.5 shrink-0" />
                    {{ point }}
                </li>
            </ul>
        </article>
    </div>
</template>
