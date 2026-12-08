<script setup lang="ts">
import { ref } from 'vue';
import { ChevronDown } from '@lucide/vue';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';

defineProps<{
    items: { q: string; a: string }[];
}>();

const openIndex = ref<number | null>(0);
</script>

<template>
    <div class="divide-line border-line bg-surface divide-y rounded-xl border">
        <Collapsible
            v-for="(item, index) in items"
            :key="item.q"
            :open="openIndex === index"
            @update:open="(open: boolean) => (openIndex = open ? index : null)"
        >
            <CollapsibleTrigger
                class="text-ink hover:bg-brass-soft/40 focus-visible:ring-brass flex w-full items-center justify-between gap-4 px-5 py-4 text-left text-sm font-medium transition focus-visible:ring-2 focus-visible:outline-none"
            >
                {{ item.q }}
                <ChevronDown
                    class="text-ink-soft size-4 shrink-0 transition-transform duration-200"
                    :class="openIndex === index ? 'rotate-180' : ''"
                />
            </CollapsibleTrigger>
            <CollapsibleContent>
                <p class="text-ink-soft px-5 pb-5 text-sm leading-relaxed">
                    {{ item.a }}
                </p>
            </CollapsibleContent>
        </Collapsible>
    </div>
</template>
