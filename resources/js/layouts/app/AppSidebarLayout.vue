<script setup lang="ts">
import AppContent from '@/components/AppContent.vue';
import AppShell from '@/components/AppShell.vue';
import AppSidebar from '@/components/AppSidebar.vue';
import AppSidebarHeader from '@/components/AppSidebarHeader.vue';
import { Button } from '@/components/ui/button';
import { Toaster } from '@/components/ui/sonner';
import type { BreadcrumbItem, SupportSession } from '@/types';
import { useForm, usePage } from '@inertiajs/vue3';
import { initLocale } from '@/lib/locale';
import { ShieldAlert } from '@lucide/vue';
import { computed } from 'vue';

type Props = {
    breadcrumbs?: BreadcrumbItem[];
};

withDefaults(defineProps<Props>(), {
    breadcrumbs: () => [],
});

const page = usePage();
initLocale(page.props.auth?.user?.locale);

const supportSession = computed<SupportSession | null>(
    () => (page.props.supportSession as SupportSession | null) ?? null,
);

const exitSupportForm = useForm();

function exitSupportMode() {
    exitSupportForm.post('/platform/support/access/exit');
}
</script>

<template>
    <AppShell variant="sidebar">
        <AppSidebar />
        <AppContent variant="sidebar" class="min-w-0 overflow-x-clip">
            <AppSidebarHeader :breadcrumbs="breadcrumbs" />
            <div
                v-if="supportSession"
                class="flex flex-wrap items-center justify-between gap-3 border-b border-amber-300 bg-amber-50 px-4 py-2 text-sm text-amber-950 dark:border-amber-800 dark:bg-amber-950/60 dark:text-amber-100"
            >
                <div class="flex items-center gap-2">
                    <ShieldAlert class="h-4 w-4 shrink-0" />
                    <span class="font-medium">
                        Support Mode Active ({{ supportSession.scope }})
                    </span>
                    <span class="text-xs opacity-85">
                        Tenant #{{ supportSession.tenant_id }}
                        <template v-if="supportSession.reason_code">
                            · Reason: {{ supportSession.reason_code }}
                        </template>
                    </span>
                </div>
                <Button
                    size="sm"
                    variant="outline"
                    :disabled="exitSupportForm.processing"
                    class="h-7 border-amber-400 bg-white/80 text-xs text-amber-950 hover:bg-white dark:border-amber-700 dark:bg-amber-900/60 dark:text-amber-100"
                    @click="exitSupportMode"
                >
                    Exit Support Mode
                </Button>
            </div>
            <slot />
        </AppContent>
        <Toaster />
    </AppShell>
</template>
