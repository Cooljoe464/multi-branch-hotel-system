<script setup lang="ts">
import type { HTMLAttributes } from 'vue';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { cn } from '@/lib/utils';

const props = defineProps<{
    title: string;
    subtitle?: string;
    loading?: boolean;
    class?: HTMLAttributes['class'];
}>();
</script>

<template>
    <Card
        :class="
            cn(
                'border-border/60 bg-card/95 animate-in fade-in slide-in-from-bottom-2 fill-mode-both flex flex-col gap-3 py-5 shadow-xs backdrop-blur-md transition-all duration-300 hover:shadow-md',
                props.class,
            )
        "
    >
        <CardHeader
            class="flex flex-row items-start justify-between gap-4 space-y-0 px-5 pb-1"
        >
            <div class="space-y-0.5">
                <CardTitle
                    class="text-foreground text-base font-semibold tracking-tight"
                >
                    {{ title }}
                </CardTitle>
                <p v-if="subtitle" class="text-muted-foreground text-xs">
                    {{ subtitle }}
                </p>
            </div>
            <div v-if="$slots['header-action']" class="shrink-0">
                <slot name="header-action" />
            </div>
        </CardHeader>
        <CardContent class="flex-1 px-5 pt-0">
            <div
                v-if="loading"
                class="bg-muted/50 h-64 w-full animate-pulse rounded-lg"
            />
            <slot v-else />
        </CardContent>
    </Card>
</template>
