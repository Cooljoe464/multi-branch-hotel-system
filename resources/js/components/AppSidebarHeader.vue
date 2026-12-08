<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { PanelLeft } from '@lucide/vue';
import { computed } from 'vue';
import Breadcrumbs from '@/components/Breadcrumbs.vue';
import PropertySwitcher from '@/components/PropertySwitcher.vue';
import { useCan } from '@/composables/useCan';
import { useSidebar } from '@/composables/useSidebar';
import type { BreadcrumbItem } from '@/types';

withDefaults(
    defineProps<{
        breadcrumbs?: BreadcrumbItem[];
    }>(),
    {
        breadcrumbs: () => [],
    },
);

const page = usePage();
const { toggleSidebar, openMobileSidebar } = useSidebar();
const { hasRole } = useCan();

const showPropertySwitcher = computed(() => {
    const branch = page.props.branchContext ?? page.props.branch;

    if (!branch?.current) {
        return false;
    }

    return (
        hasRole('Property Owner') ||
        hasRole('Branch GM') ||
        branch.can_switch
    );
});
</script>

<template>
    <header
        class="border-border bg-background sticky top-0 z-20 flex h-16 shrink-0 items-center gap-2 border-b px-4"
    >
        <button
            type="button"
            class="text-muted-foreground hover:bg-accent hidden rounded-lg p-2 lg:inline-flex"
            aria-label="Toggle sidebar"
            @click="toggleSidebar"
        >
            <PanelLeft class="h-5 w-5" />
        </button>
        <button
            type="button"
            class="text-muted-foreground hover:bg-accent rounded-lg p-2 lg:hidden"
            aria-label="Open menu"
            @click="openMobileSidebar"
        >
            <PanelLeft class="h-5 w-5" />
        </button>
        <template v-if="breadcrumbs && breadcrumbs.length > 0">
            <Breadcrumbs :breadcrumbs="breadcrumbs" />
        </template>
        <div class="ms-auto flex items-center gap-2">
            <PropertySwitcher v-if="showPropertySwitcher" />
        </div>
    </header>
</template>
