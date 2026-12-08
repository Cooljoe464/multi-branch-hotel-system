<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { Badge } from '@/components/ui/badge';

interface PlatformAccessEvent {
    id: number;
    description: string;
    event: string | null;
    properties: {
        scope?: string;
        reason?: string;
        support_user_email?: string;
        expires_at?: string;
    };
    created_at: string | null;
}

defineProps<{ events: PlatformAccessEvent[] }>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: '/dashboard' },
            { title: 'Platform Access Log', href: '#' },
        ],
    },
});
</script>

<template>
    <Head title="Platform Access Log" />
    <div class="space-y-6 p-6">
        <header>
            <h1 class="text-2xl font-semibold">Platform Access Log</h1>
            <p class="text-muted-foreground mt-1 text-sm">
                Every time platform support staff opened or closed access to
                this account. This is the only way platform access appears
                inside your workspace.
            </p>
        </header>

        <section class="rounded-lg border p-4">
            <div
                v-if="events.length === 0"
                class="text-muted-foreground text-sm"
            >
                No platform support access has been recorded for this account.
            </div>
            <table v-else class="w-full text-left text-sm">
                <thead class="text-muted-foreground">
                    <tr>
                        <th class="py-2">When</th>
                        <th>Event</th>
                        <th>Scope</th>
                        <th>Platform user</th>
                        <th>Reason</th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="event in events"
                        :key="event.id"
                        class="border-t"
                    >
                        <td class="py-2">{{ event.created_at }}</td>
                        <td>
                            <Badge variant="outline">{{
                                event.event ?? 'access'
                            }}</Badge>
                        </td>
                        <td>{{ event.properties.scope ?? '—' }}</td>
                        <td>
                            {{ event.properties.support_user_email ?? '—' }}
                        </td>
                        <td class="text-muted-foreground">
                            {{ event.properties.reason ?? '—' }}
                        </td>
                    </tr>
                </tbody>
            </table>
        </section>
    </div>
</template>
