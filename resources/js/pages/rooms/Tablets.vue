<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { Button } from '@/components/ui/button';
import { Badge } from '@/components/ui/badge';

interface Branch {
    id: number;
    name: string;
}
interface Session {
    id: number;
    room: string | null;
    reservation: string | null;
    device_id: string | null;
    last_active_at: string | null;
    wiped_at: string | null;
}

defineProps<{
    branch: Branch;
    sessions: Session[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: '/dashboard' },
            { title: 'Tablets', href: '/rooms' },
        ],
    },
});

const wipeForm = useForm({ tablet_session_id: null as number | null });

const wipe = (id: number) => {
    wipeForm.tablet_session_id = id;
    wipeForm.post('/tablet/wipe');
};
</script>

<template>
    <Head title="Room Tablets" />
    <div class="p-6">
        <h1 class="text-foreground mb-6 text-2xl font-bold">Room Tablets</h1>

        <div class="border-border rounded-lg border">
            <table class="w-full caption-bottom text-sm">
                <thead class="bg-muted/50">
                    <tr>
                        <th
                            class="text-muted-foreground h-12 px-4 text-left font-medium"
                        >
                            Room
                        </th>
                        <th
                            class="text-muted-foreground h-12 px-4 text-left font-medium"
                        >
                            Reservation
                        </th>
                        <th
                            class="text-muted-foreground h-12 px-4 text-left font-medium"
                        >
                            Device
                        </th>
                        <th
                            class="text-muted-foreground h-12 px-4 text-left font-medium"
                        >
                            Last Active
                        </th>
                        <th
                            class="text-muted-foreground h-12 px-4 text-left font-medium"
                        >
                            Status
                        </th>
                        <th
                            class="text-muted-foreground h-12 px-4 text-right font-medium"
                        >
                            Actions
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="s in sessions"
                        :key="s.id"
                        class="border-border hover:bg-muted/50 border-t"
                    >
                        <td class="text-foreground p-4">{{ s.room ?? '—' }}</td>
                        <td class="text-muted-foreground p-4 font-mono text-xs">
                            {{ s.reservation ?? '—' }}
                        </td>
                        <td class="text-muted-foreground p-4 font-mono text-xs">
                            {{ s.device_id ?? '—' }}
                        </td>
                        <td class="text-muted-foreground p-4">
                            {{ s.last_active_at ?? '—' }}
                        </td>
                        <td class="p-4">
                            <Badge variant="outline">{{
                                s.wiped_at ? 'wiped' : 'live'
                            }}</Badge>
                        </td>
                        <td class="p-4 text-right">
                            <Button
                                v-if="!s.wiped_at"
                                size="sm"
                                variant="outline"
                                :disabled="wipeForm.processing"
                                @click="wipe(s.id)"
                                >Wipe</Button
                            >
                        </td>
                    </tr>
                    <tr v-if="sessions.length === 0">
                        <td
                            colspan="6"
                            class="text-muted-foreground p-4 text-center"
                        >
                            No tablet sessions. Pair from a room to begin.
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</template>
