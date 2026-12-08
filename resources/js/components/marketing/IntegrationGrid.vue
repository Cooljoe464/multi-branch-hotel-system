<script setup lang="ts">
defineProps<{
    groups: { group: string; items: string[] }[];
}>();
</script>

<template>
    <div class="grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
        <div
            v-for="group in groups"
            :key="group.group"
            class="border-line bg-surface rounded-xl border p-5"
        >
            <p class="text-ink text-xs font-semibold tracking-widest uppercase">
                {{ group.group }}
            </p>
            <ul class="mt-4 flex flex-wrap gap-2">
                <li
                    v-for="item in group.items"
                    :key="item"
                    class="border-line bg-canvas text-ink-soft rounded-full border px-3 py-1.5 text-xs"
                >
                    {{ item }}
                </li>
            </ul>
        </div>
    </div>
</template>
