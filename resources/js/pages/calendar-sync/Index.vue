<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { useForm } from '@inertiajs/vue3';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';

interface Room {
    id: number;
    label: string;
    export_url: string | null;
}

interface Feed {
    id: number;
    name: string;
    url: string | null;
    is_active: boolean;
    last_synced_at: string | null;
    last_status: string | null;
    last_error: string | null;
    events_count: number;
    skipped_count: number;
    room_id: number;
    channel_export_url: string | null;
}

interface Block {
    id: number;
    room_label: string;
    feed_name: string | null;
    summary: string | null;
    start_date: string;
    end_date: string;
    nights: number;
}

defineProps<{
    rooms: Room[];
    feeds: Feed[];
    blocks: Block[];
    conflicts: Array<Record<string, unknown>>;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: '/dashboard' },
            { title: 'Calendar Sync', href: '/calendar-sync' },
        ],
    },
});

const feedForm = useForm({
    room_id: '',
    name: '',
    url: '',
});
const actionForm = useForm();
const toggleForm = useForm({
    is_active: false,
});

const addFeed = () => {
    feedForm.post('/calendar-sync/feeds', {
        preserveScroll: true,
        onSuccess: () => {
            feedForm.reset();
        },
    });
};

const toggleFeed = (id: number, is_active: boolean) => {
    toggleForm.is_active = !is_active;
    toggleForm.put(`/calendar-sync/feeds/${id}`);
};

const syncFeed = (id: number) =>
    actionForm.post(`/calendar-sync/feeds/${id}/sync`);
const syncAll = () => actionForm.post('/calendar-sync/sync-all');
const regenerateToken = (id: number) =>
    actionForm.post(`/calendar-sync/rooms/${id}/regenerate-token`);
</script>

<template>
    <Head title="Calendar Sync" />
    <div class="space-y-6 p-6">
        <div>
            <h1 class="text-2xl font-semibold">Calendar Sync</h1>
            <p class="text-muted-foreground text-sm">
                Connect OTA iCal feeds per room and copy the per-room export
                links to channel calendar settings.
            </p>
        </div>

        <div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
            <div class="rounded-lg border p-4">
                <h2 class="mb-4 text-lg font-semibold">Add OTA feed</h2>
                <form class="space-y-3" @submit.prevent="addFeed">
                    <select
                        v-model="feedForm.room_id"
                        class="w-full rounded-md border p-2"
                        required
                    >
                        <option :value="''" disabled>Select a room</option>
                        <option
                            v-for="room in rooms"
                            :key="room.id"
                            :value="room.id"
                        >
                            {{ room.label }}
                        </option>
                    </select>
                    <input
                        v-model="feedForm.name"
                        type="text"
                        placeholder="Feed name"
                        class="w-full rounded-md border p-2"
                        required
                    />
                    <input
                        v-model="feedForm.url"
                        type="url"
                        placeholder="https://.../calendar.ics"
                        class="w-full rounded-md border p-2"
                        required
                    />
                    <Button type="submit">Add feed</Button>
                </form>
            </div>

            <div class="rounded-lg border p-4">
                <h2 class="mb-4 text-lg font-semibold">Rooms</h2>
                <ul class="space-y-2">
                    <li v-for="room in rooms" :key="room.id">
                        <span class="font-medium">{{ room.label }}</span>
                        <div class="text-muted-foreground truncate text-xs">
                            {{ room.export_url }}
                        </div>
                    </li>
                </ul>
            </div>
        </div>

        <div class="rounded-lg border p-4">
            <h2 class="mb-4 text-lg font-semibold">Feeds</h2>
            <table class="w-full text-sm">
                <thead>
                    <tr class="text-left">
                        <th>Name</th>
                        <th>Room</th>
                        <th>Status</th>
                        <th>Last sync</th>
                        <th class="text-right">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="feed in feeds" :key="feed.id">
                        <td>{{ feed.name }}</td>
                        <td>{{ feed.room_id }}</td>
                        <td>
                            <Badge
                                :variant="
                                    feed.is_active ? 'default' : 'outline'
                                "
                            >
                                {{ feed.is_active ? 'Active' : 'Paused' }}
                            </Badge>
                        </td>
                        <td>
                            {{
                                feed.last_synced_at
                                    ? new Date(
                                          feed.last_synced_at,
                                      ).toLocaleString()
                                    : 'Never'
                            }}
                        </td>
                        <td class="text-right">
                            <Button
                                variant="outline"
                                size="sm"
                                @click="syncFeed(feed.id)"
                                >Sync</Button
                            >
                            <Button
                                variant="outline"
                                size="sm"
                                @click="toggleFeed(feed.id, feed.is_active)"
                                >Toggle</Button
                            >
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div class="rounded-lg border p-4">
            <div class="mb-4 flex items-center justify-between">
                <h2 class="text-lg font-semibold">
                    Blocked dates (imported events)
                </h2>
                <Button variant="outline" size="sm" @click="syncAll"
                    >Sync all</Button
                >
            </div>
            <table class="w-full text-sm">
                <thead>
                    <tr class="text-left">
                        <th>Room</th>
                        <th>Feed</th>
                        <th>Summary</th>
                        <th>From</th>
                        <th>To</th>
                        <th class="text-right">Nights</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="block in blocks" :key="block.id">
                        <td>{{ block.room_label }}</td>
                        <td>{{ block.feed_name }}</td>
                        <td>{{ block.summary }}</td>
                        <td>{{ block.start_date }}</td>
                        <td>{{ block.end_date }}</td>
                        <td class="text-right">{{ block.nights }}</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div v-if="conflicts.length" class="rounded-lg border p-4">
            <h2 class="mb-2 text-lg font-semibold">
                Double bookings (imported blocks overlap bookings)
            </h2>
            <ul class="text-sm">
                <li v-for="(conflict, index) in conflicts" :key="index">
                    Room type {{ conflict.room_type_id }}, {{ conflict.date }}:
                    sold {{ conflict.sold }}, blocked {{ conflict.blocked }},
                    total {{ conflict.total_rooms }}
                </li>
            </ul>
        </div>
    </div>
</template>
