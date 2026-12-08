<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';

interface ChannelProvider {
    id: number;
    provider: string;
    is_active: boolean;
    last_sync_at: string | null;
    channel_reservations_count: number;
    channel_rates_count: number;
}

const props = defineProps<{ channelProviders: ChannelProvider[] }>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: '/dashboard' },
            { title: 'Channels', href: '/channels' },
        ],
    },
});

const providerLabel: Record<string, string> = {
    booking_com: 'Booking.com',
    expedia: 'Expedia',
    agoda: 'Agoda',
};
const syncForm = useForm();
const pullForm = useForm();

const sync = (id: number) => syncForm.post(`/channels/${id}/sync`);
const pull = (id: number) => pullForm.post(`/channels/${id}/pull`);
</script>

<template>
    <Head title="Channel Manager" />
    <div class="p-6">
        <h1 class="text-foreground mb-6 text-2xl font-bold">Channel Manager</h1>
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 md:grid-cols-3">
            <div
                v-for="provider in channelProviders"
                :key="provider.id"
                class="bg-card border-border rounded-lg border p-4 shadow"
            >
                <div class="mb-2 flex items-center justify-between">
                    <span class="text-foreground text-lg font-bold">{{
                        providerLabel[provider.provider] || provider.provider
                    }}</span>
                    <Badge
                        :class="
                            provider.is_active
                                ? 'bg-green-100 text-green-800 dark:bg-green-900 dark:text-green-300'
                                : 'bg-muted text-muted-foreground'
                        "
                        variant="outline"
                        >{{ provider.is_active ? 'Active' : 'Inactive' }}</Badge
                    >
                </div>
                <div class="text-muted-foreground mb-1 text-sm">
                    Reservations synced:
                    {{ provider.channel_reservations_count }}
                </div>
                <div class="text-muted-foreground mb-1 text-sm">
                    Mapped rates: {{ provider.channel_rates_count }}
                </div>
                <div class="text-muted-foreground mb-3 text-xs">
                    Last sync:
                    {{
                        provider.last_sync_at
                            ? new Date(provider.last_sync_at).toLocaleString()
                            : 'Never'
                    }}
                </div>
                <div class="flex gap-1">
                    <Button
                        variant="outline"
                        size="sm"
                        class="flex-1"
                        :disabled="syncForm.processing"
                        @click="sync(provider.id)"
                        >Sync Rates</Button
                    ><Button
                        variant="outline"
                        size="sm"
                        class="flex-1"
                        :disabled="pullForm.processing"
                        @click="pull(provider.id)"
                        >Pull Bookings</Button
                    >
                </div>
            </div>
            <div
                v-if="channelProviders.length === 0"
                class="text-muted-foreground col-span-full py-12 text-center"
            >
                No channel providers configured.
            </div>
        </div>
    </div>
</template>
