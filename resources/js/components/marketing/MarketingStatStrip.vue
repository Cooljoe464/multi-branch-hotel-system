<script setup lang="ts">
defineProps<{
    items: { value: string; label: string }[];
}>();
</script>

<template>
    <dl
        class="border-line bg-line grid grid-cols-2 gap-px overflow-hidden rounded-xl border sm:grid-cols-4"
    >
        <div
            v-for="item in items"
            :key="item.value"
            class="bg-surface px-5 py-6"
        >
            <dt class="font-display text-ink text-2xl leading-none">
                {{ item.value }}
            </dt>
            <dd class="text-ink-soft mt-2 text-xs leading-relaxed">
                {{ item.label }}
            </dd>
        </div>
    </dl>
</template>
