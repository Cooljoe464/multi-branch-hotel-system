<script setup lang="ts">
import { ref, computed } from 'vue';
import { Head, router, Link, useForm, usePage } from '@inertiajs/vue3';
import { ImagePlus, Trash2 } from '@lucide/vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Dialog,
    DialogContent,
    DialogHeader,
    DialogTitle,
    DialogFooter,
} from '@/components/ui/dialog';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Checkbox } from '@/components/ui/checkbox';
import Pagination from '@/components/ui/pagination/Pagination.vue';

interface RoomType {
    id: number;
    name: string;
    code: string;
    base_rate: number;
    images?: string[];
    image_urls?: string[];
}

interface Room {
    id: number;
    number: string;
    floor: string;
    wing: string;
    status: string;
    room_type: RoomType;
    is_accessible: boolean;
    is_smoking: boolean;
    is_active: boolean;
}

const props = defineProps<{
    rooms: {
        data: Room[];
        current_page: number;
        last_page: number;
        per_page: number;
        total: number;
    };
    roomTypes: RoomType[];
    floors: string[];
    filters: {
        status?: string;
        floor?: string;
    };
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: '/dashboard' },
            { title: 'Rooms', href: '/rooms' },
        ],
    },
});

const showCreateModal = ref(false);
const selectedRoom = ref<Room | null>(null);
const showEditModal = ref(false);
const showStatusModal = ref(false);

const page = usePage();
const canViewPhotos = computed(() =>
    ((page.props.auth?.permissions as string[] | undefined) ?? []).includes(
        'rooms.view',
    ),
);
const canManagePhotos = computed(() =>
    ((page.props.auth?.permissions as string[] | undefined) ?? []).includes(
        'rooms.manage',
    ),
);
const photoForm = useForm({ images: [] as File[] });
const uploadingType = ref<number | null>(null);
function uploadPhotos(roomType: RoomType, event: Event): void {
    const input = event.target as HTMLInputElement;
    const files = Array.from(input.files ?? []);

    if (files.length === 0) {
        return;
    }

    photoForm.images = files;
    uploadingType.value = roomType.id;

    photoForm.post(`/room-types/${roomType.id}/images`, {
        forceFormData: true,
        preserveScroll: true,
        onFinish: () => {
            uploadingType.value = null;
            input.value = '';
        },
    });
}

function removePhoto(roomType: RoomType, path: string): void {
    if (!confirm('Remove this photo?')) {
        return;
    }

    router.delete(`/room-types/${roomType.id}/images`, {
        data: { path },
        preserveScroll: true,
    });
}

const form = useForm({
    room_type_id: '',
    number: '',
    floor: '',
    wing: '',
    is_accessible: false,
    is_smoking: false,
    notes: '',
});

const showBulkModal = ref(false);
const bulkForm = useForm({
    room_type_id: '',
    floor: '',
    wing: '',
    prefix: '',
    start_number: 1 as number | string,
    count: 10 as number | string,
    is_accessible: false,
    is_smoking: false,
});

const bulkPreview = computed(() => {
    const start = Number(bulkForm.start_number) || 0;
    const count = Math.min(Math.max(Number(bulkForm.count) || 0, 0), 200);

    return Array.from(
        { length: count },
        (_, i) => `${bulkForm.prefix}${start + i}`,
    );
});

function openBulk(): void {
    bulkForm.clearErrors();
    bulkForm.room_type_id = props.roomTypes[0]
        ? String(props.roomTypes[0].id)
        : '';
    bulkForm.floor = '';
    bulkForm.wing = '';
    bulkForm.prefix = '';
    bulkForm.start_number = 101;
    bulkForm.count = 10;
    bulkForm.is_accessible = false;
    bulkForm.is_smoking = false;
    showBulkModal.value = true;
}

function submitBulk(): void {
    bulkForm.transform((data) => ({
        ...data,
        start_number: Number(data.start_number),
        count: Number(data.count),
    }));

    bulkForm.post('/rooms/bulk', {
        preserveScroll: true,
        onSuccess: () => {
            showBulkModal.value = false;
        },
    });
}

const editForm = useForm({
    room_type_id: '',
    floor: '',
    wing: '',
    is_accessible: false,
    is_smoking: false,
    is_active: true,
    notes: '',
});

const statusForm = useForm({
    status: '',
});

const filterForm = ref({
    status: props.filters.status || '',
    floor: props.filters.floor || '',
});

const statusBadgeVariant: Record<string, string> = {
    available:
        'bg-green-100 text-green-800 border-green-300 dark:bg-green-900 dark:text-green-300 dark:border-green-700',
    occupied:
        'bg-red-100 text-red-800 border-red-300 dark:bg-red-900 dark:text-red-300 dark:border-red-700',
    dirty: 'bg-yellow-100 text-yellow-800 border-yellow-300 dark:bg-yellow-900 dark:text-yellow-300 dark:border-yellow-700',
    out_of_order: 'bg-muted text-muted-foreground border-border',
};

const submitCreate = () => {
    form.post('/rooms', {
        onSuccess: () => {
            showCreateModal.value = false;
            form.reset();
        },
    });
};

const openEdit = (room: Room) => {
    selectedRoom.value = room;
    editForm.room_type_id = String(room.room_type.id);
    editForm.floor = room.floor;
    editForm.wing = room.wing;
    editForm.is_accessible = room.is_accessible;
    editForm.is_smoking = room.is_smoking;
    editForm.is_active = room.is_active;
    editForm.notes = '';
    showEditModal.value = true;
};

const submitEdit = () => {
    if (!selectedRoom.value) return;
    editForm.put(`/rooms/${selectedRoom.value.id}`, {
        onSuccess: () => {
            showEditModal.value = false;
            selectedRoom.value = null;
        },
    });
};

const openStatus = (room: Room) => {
    selectedRoom.value = room;
    statusForm.status = room.status;
    showStatusModal.value = true;
};

const submitStatus = () => {
    if (!selectedRoom.value) return;
    statusForm.patch(`/rooms/${selectedRoom.value.id}/status`, {
        onSuccess: () => {
            showStatusModal.value = false;
            selectedRoom.value = null;
        },
    });
};

const deleteRoomForm = useForm();

const deleteRoom = (room: Room) => {
    if (confirm(`Delete room ${room.number}?`)) {
        deleteRoomForm.delete(`/rooms/${room.id}`);
    }
};

const applyFilters = () => {
    router.get('/rooms', filterForm.value, {
        preserveState: true,
        replace: true,
    });
};

const goToPage = (page: number) => {
    router.get(
        '/rooms',
        { ...filterForm.value, page },
        {
            preserveState: true,
            replace: true,
        },
    );
};
</script>

<template>
    <div class="p-4 md:p-6">
        <div
            class="mb-6 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between"
        >
            <h1 class="text-foreground text-2xl font-bold">Rooms</h1>
            <div class="flex flex-wrap gap-2">
                <Button variant="outline" as-child>
                    <Link href="/room-types">Room types</Link>
                </Button>
                <Button
                    v-if="canManagePhotos"
                    variant="outline"
                    @click="openBulk"
                >
                    Bulk add rooms
                </Button>
                <Button v-if="canManagePhotos" @click="showCreateModal = true">
                    Add Room
                </Button>
                <Button v-if="canManagePhotos" variant="outline" as-child>
                    <Link href="/admin/import/rooms">Import Rooms</Link>
                </Button>
                <Button v-if="canManagePhotos" variant="outline" as-child>
                    <Link href="/admin/import/template/rooms"
                        >Download Template</Link
                    >
                </Button>
            </div>
        </div>

        <!-- Property photos (shown on the public booking engine) -->
        <div
            v-if="canViewPhotos && roomTypes.length > 0"
            class="border-border mb-6 rounded-lg border p-4"
        >
            <div class="mb-4">
                <h2 class="text-foreground text-lg font-semibold">
                    Property photos
                </h2>
                <p class="text-muted-foreground text-sm">
                    Room-type photos are shown in the public booking engine.
                    <template v-if="canManagePhotos">
                        Upload one or more images per room type.
                    </template>
                    <template v-else>
                        Ask a property owner or manager to add photos.
                    </template>
                </p>
            </div>

            <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                <div
                    v-for="type in roomTypes"
                    :key="type.id"
                    class="border-border rounded-lg border p-3"
                >
                    <div class="mb-2 flex items-start justify-between gap-2">
                        <div>
                            <div class="text-foreground font-medium">
                                {{ type.name }}
                            </div>
                            <div class="text-muted-foreground text-xs">
                                {{ type.image_urls?.length ?? 0 }} photo(s)
                            </div>
                        </div>
                        <label
                            v-if="canManagePhotos"
                            class="border-input hover:bg-accent inline-flex cursor-pointer items-center gap-1 rounded-md border px-2 py-1 text-xs font-medium"
                        >
                            <ImagePlus class="size-3.5" />
                            {{
                                uploadingType === type.id
                                    ? 'Uploading…'
                                    : 'Upload'
                            }}
                            <input
                                type="file"
                                accept="image/jpeg,image/png,image/webp"
                                multiple
                                class="hidden"
                                :disabled="uploadingType === type.id"
                                @change="uploadPhotos(type, $event)"
                            />
                        </label>
                    </div>

                    <div
                        v-if="type.image_urls?.length"
                        class="grid grid-cols-3 gap-2"
                    >
                        <div
                            v-for="(url, index) in type.image_urls"
                            :key="url"
                            class="group border-border relative aspect-square overflow-hidden rounded border"
                        >
                            <img
                                :src="url"
                                :alt="`${type.name} photo ${index + 1}`"
                                class="h-full w-full object-cover"
                            />
                            <button
                                v-if="canManagePhotos"
                                type="button"
                                class="absolute top-1 right-1 rounded bg-black/60 p-1 text-white opacity-0 transition group-hover:opacity-100"
                                aria-label="Remove photo"
                                @click="
                                    removePhoto(
                                        type,
                                        type.images?.[index] ?? '',
                                    )
                                "
                            >
                                <Trash2 class="size-3" />
                            </button>
                        </div>
                    </div>
                    <div
                        v-else
                        class="text-muted-foreground rounded border border-dashed p-4 text-center text-xs"
                    >
                        No photos yet.
                    </div>
                </div>
            </div>
        </div>

        <!-- Filters -->
        <div class="mb-4 flex flex-col gap-4 sm:flex-row">
            <Select
                v-model="filterForm.status"
                class="sm:max-w-xs"
                aria-label="Filter by status"
                @update:model-value="applyFilters"
            >
                <SelectTrigger>
                    <SelectValue placeholder="All Statuses" />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem value="available">Available</SelectItem>
                    <SelectItem value="occupied">Occupied</SelectItem>
                    <SelectItem value="dirty">Dirty</SelectItem>
                    <SelectItem value="out_of_order">Out of Order</SelectItem>
                </SelectContent>
            </Select>
            <Select
                v-model="filterForm.floor"
                class="sm:max-w-xs"
                aria-label="Filter by floor"
                @update:model-value="applyFilters"
            >
                <SelectTrigger>
                    <SelectValue placeholder="All Floors" />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem
                        v-for="floor in floors"
                        :key="floor"
                        :value="floor"
                    >
                        Floor {{ floor }}
                    </SelectItem>
                </SelectContent>
            </Select>
        </div>

        <!-- Room Grid -->
        <div
            class="grid grid-cols-1 gap-4 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-4"
        >
            <div
                v-for="room in rooms.data"
                :key="room.id"
                class="bg-card border-border rounded-lg border p-4 shadow transition-shadow hover:shadow-md"
            >
                <div class="mb-2 flex items-center justify-between">
                    <span class="text-foreground text-lg font-bold">{{
                        room.number
                    }}</span>
                    <Badge
                        :class="
                            statusBadgeVariant[room.status] ??
                            'bg-muted text-muted-foreground border-border'
                        "
                        variant="outline"
                    >
                        {{ room.status.replace('_', ' ') }}
                    </Badge>
                </div>
                <div class="text-muted-foreground mb-2 text-sm">
                    {{ room.room_type.name }}
                </div>
                <div class="text-muted-foreground mb-3 text-xs">
                    Floor {{ room.floor
                    }}{{ room.wing ? ` - ${room.wing}` : '' }}
                    <span v-if="room.is_accessible" class="ml-2">♿</span>
                    <span v-if="room.is_smoking" class="ml-2">🚬</span>
                </div>
                <div class="flex gap-1">
                    <Button
                        variant="outline"
                        size="sm"
                        class="flex-1"
                        @click="openStatus(room)"
                    >
                        Status
                    </Button>
                    <Button
                        variant="outline"
                        size="sm"
                        class="flex-1"
                        @click="openEdit(room)"
                    >
                        Edit
                    </Button>
                    <Button
                        variant="destructive"
                        size="sm"
                        aria-label="Delete room"
                        :disabled="deleteRoomForm.processing"
                        @click="deleteRoom(room)"
                    >
                        ×
                    </Button>
                </div>
            </div>
        </div>

        <div class="mt-4">
            <Pagination :data="rooms" label="rooms" @page-change="goToPage" />
        </div>

        <!-- Bulk Add Rooms Modal -->
        <Dialog :open="showBulkModal" @update:open="showBulkModal = $event">
            <DialogContent class="max-w-lg">
                <DialogHeader>
                    <DialogTitle>Bulk add rooms</DialogTitle>
                </DialogHeader>
                <form id="bulk-room-form" @submit.prevent="submitBulk">
                    <div class="space-y-4">
                        <div class="grid gap-2">
                            <Label>Room Type</Label>
                            <Select v-model="bulkForm.room_type_id">
                                <SelectTrigger>
                                    <SelectValue placeholder="Select type" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem
                                        v-for="type in roomTypes"
                                        :key="type.id"
                                        :value="String(type.id)"
                                    >
                                        {{ type.name }}
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                            <p
                                v-if="bulkForm.errors.room_type_id"
                                class="text-destructive text-xs"
                            >
                                {{ bulkForm.errors.room_type_id }}
                            </p>
                        </div>

                        <div class="grid grid-cols-2 gap-4">
                            <div class="grid gap-2">
                                <Label for="bulk-floor">Floor</Label>
                                <Input
                                    id="bulk-floor"
                                    v-model="bulkForm.floor"
                                    type="text"
                                    placeholder="1"
                                />
                            </div>
                            <div class="grid gap-2">
                                <Label for="bulk-wing">Wing</Label>
                                <Input
                                    id="bulk-wing"
                                    v-model="bulkForm.wing"
                                    type="text"
                                    placeholder="Optional"
                                />
                            </div>
                        </div>

                        <div class="grid grid-cols-3 gap-4">
                            <div class="grid gap-2">
                                <Label for="bulk-prefix">Prefix</Label>
                                <Input
                                    id="bulk-prefix"
                                    v-model="bulkForm.prefix"
                                    type="text"
                                    placeholder="e.g. A"
                                />
                            </div>
                            <div class="grid gap-2">
                                <Label for="bulk-start">Start number</Label>
                                <Input
                                    id="bulk-start"
                                    v-model="bulkForm.start_number"
                                    type="number"
                                    min="1"
                                    max="9999"
                                />
                            </div>
                            <div class="grid gap-2">
                                <Label for="bulk-count">How many</Label>
                                <Input
                                    id="bulk-count"
                                    v-model="bulkForm.count"
                                    type="number"
                                    min="1"
                                    max="200"
                                />
                            </div>
                        </div>
                        <p
                            v-if="bulkForm.errors.start_number"
                            class="text-destructive text-xs"
                        >
                            {{ bulkForm.errors.start_number }}
                        </p>
                        <p
                            v-if="bulkForm.errors.count"
                            class="text-destructive text-xs"
                        >
                            {{ bulkForm.errors.count }}
                        </p>

                        <div class="flex gap-4">
                            <label class="flex items-center gap-2 text-sm">
                                <input
                                    v-model="bulkForm.is_accessible"
                                    type="checkbox"
                                />
                                Accessible
                            </label>
                            <label class="flex items-center gap-2 text-sm">
                                <input
                                    v-model="bulkForm.is_smoking"
                                    type="checkbox"
                                />
                                Smoking
                            </label>
                        </div>

                        <div class="border-border rounded-lg border p-3">
                            <p class="text-muted-foreground mb-2 text-xs">
                                {{ bulkPreview.length }} room(s) will be
                                created:
                            </p>
                            <div class="flex flex-wrap gap-1.5">
                                <span
                                    v-for="number in bulkPreview.slice(0, 15)"
                                    :key="number"
                                    class="bg-muted rounded px-2 py-0.5 font-mono text-xs"
                                >
                                    {{ number }}
                                </span>
                                <span
                                    v-if="bulkPreview.length > 15"
                                    class="text-muted-foreground text-xs"
                                >
                                    +{{ bulkPreview.length - 15 }} more
                                </span>
                            </div>
                        </div>
                    </div>
                </form>
                <DialogFooter>
                    <Button variant="outline" @click="showBulkModal = false">
                        Cancel
                    </Button>
                    <Button
                        type="submit"
                        form="bulk-room-form"
                        :disabled="
                            bulkForm.processing || bulkPreview.length === 0
                        "
                    >
                        Create {{ bulkPreview.length }} room(s)
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <!-- Create Modal -->
        <Dialog :open="showCreateModal" @update:open="showCreateModal = $event">
            <DialogContent class="max-w-lg">
                <DialogHeader>
                    <DialogTitle>Add New Room</DialogTitle>
                </DialogHeader>
                <form id="create-room-form" @submit.prevent="submitCreate">
                    <div class="space-y-4">
                        <div class="grid gap-2">
                            <Label>Room Type</Label>
                            <Select
                                v-model="form.room_type_id"
                                aria-label="Room Type"
                            >
                                <SelectTrigger>
                                    <SelectValue placeholder="Select type" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem
                                        v-for="type in roomTypes"
                                        :key="type.id"
                                        :value="String(type.id)"
                                    >
                                        {{ type.name }} - ${{
                                            type.base_rate
                                        }}/night
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                        </div>
                        <div class="grid gap-2">
                            <Label for="room-number">Room Number</Label>
                            <Input
                                id="room-number"
                                v-model="form.number"
                                type="text"
                                required
                            />
                        </div>
                        <div class="grid grid-cols-2 gap-4">
                            <div class="grid gap-2">
                                <Label for="room-floor">Floor</Label>
                                <Input
                                    id="room-floor"
                                    v-model="form.floor"
                                    type="text"
                                />
                            </div>
                            <div class="grid gap-2">
                                <Label for="room-wing">Wing</Label>
                                <Input
                                    id="room-wing"
                                    v-model="form.wing"
                                    type="text"
                                />
                            </div>
                        </div>
                        <div class="flex gap-4">
                            <label class="flex items-center gap-2">
                                <Checkbox
                                    :checked="form.is_accessible"
                                    @update:checked="
                                        form.is_accessible = $event
                                    "
                                />
                                <span class="text-foreground text-sm"
                                    >Accessible</span
                                >
                            </label>
                            <label class="flex items-center gap-2">
                                <Checkbox
                                    :checked="form.is_smoking"
                                    @update:checked="form.is_smoking = $event"
                                />
                                <span class="text-foreground text-sm"
                                    >Smoking</span
                                >
                            </label>
                        </div>
                    </div>
                </form>
                <DialogFooter>
                    <div class="flex justify-end gap-2">
                        <Button
                            variant="outline"
                            @click="showCreateModal = false"
                        >
                            Cancel
                        </Button>
                        <Button
                            type="submit"
                            form="create-room-form"
                            :disabled="form.processing"
                        >
                            Create Room
                        </Button>
                    </div>
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <!-- Edit Modal -->
        <Dialog :open="showEditModal" @update:open="showEditModal = $event">
            <DialogContent class="max-w-lg">
                <DialogHeader>
                    <DialogTitle
                        >Edit Room {{ selectedRoom?.number }}</DialogTitle
                    >
                </DialogHeader>
                <form id="edit-room-form" @submit.prevent="submitEdit">
                    <div class="space-y-4">
                        <div class="grid gap-2">
                            <Label>Room Type</Label>
                            <Select
                                :model-value="String(editForm.room_type_id)"
                                @update:model-value="
                                    editForm.room_type_id = String($event ?? '')
                                "
                                aria-label="Room Type"
                            >
                                <SelectTrigger>
                                    <SelectValue placeholder="Select type" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem
                                        v-for="type in roomTypes"
                                        :key="type.id"
                                        :value="String(type.id)"
                                    >
                                        {{ type.name }}
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                        </div>
                        <div class="grid grid-cols-2 gap-4">
                            <div class="grid gap-2">
                                <Label for="edit-floor">Floor</Label>
                                <Input
                                    id="edit-floor"
                                    v-model="editForm.floor"
                                    type="text"
                                />
                            </div>
                            <div class="grid gap-2">
                                <Label for="edit-wing">Wing</Label>
                                <Input
                                    id="edit-wing"
                                    v-model="editForm.wing"
                                    type="text"
                                />
                            </div>
                        </div>
                        <div class="flex gap-4">
                            <label class="flex items-center gap-2">
                                <Checkbox
                                    :checked="editForm.is_accessible"
                                    @update:checked="
                                        editForm.is_accessible = $event
                                    "
                                />
                                <span class="text-foreground text-sm"
                                    >Accessible</span
                                >
                            </label>
                            <label class="flex items-center gap-2">
                                <Checkbox
                                    :checked="editForm.is_smoking"
                                    @update:checked="
                                        editForm.is_smoking = $event
                                    "
                                />
                                <span class="text-foreground text-sm"
                                    >Smoking</span
                                >
                            </label>
                            <label class="flex items-center gap-2">
                                <Checkbox
                                    :checked="editForm.is_active"
                                    @update:checked="
                                        editForm.is_active = $event
                                    "
                                />
                                <span class="text-foreground text-sm"
                                    >Active</span
                                >
                            </label>
                        </div>
                    </div>
                </form>
                <DialogFooter>
                    <div class="flex justify-end gap-2">
                        <Button
                            variant="outline"
                            @click="showEditModal = false"
                        >
                            Cancel
                        </Button>
                        <Button
                            type="submit"
                            form="edit-room-form"
                            :disabled="editForm.processing"
                        >
                            Save Changes
                        </Button>
                    </div>
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <!-- Status Modal -->
        <Dialog :open="showStatusModal" @update:open="showStatusModal = $event">
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>
                        Room {{ selectedRoom?.number }} Status
                    </DialogTitle>
                </DialogHeader>
                <form id="status-room-form" @submit.prevent="submitStatus">
                    <div class="space-y-2">
                        <label
                            v-for="status in [
                                'available',
                                'occupied',
                                'dirty',
                                'out_of_order',
                            ]"
                            :key="status"
                            class="border-border hover:bg-accent flex cursor-pointer items-center gap-3 rounded-lg border p-3"
                            :class="{
                                'bg-accent border-accent-foreground':
                                    statusForm.status === status,
                            }"
                        >
                            <input
                                v-model="statusForm.status"
                                type="radio"
                                :value="status"
                                class="text-foreground"
                            />
                            <span
                                class="text-foreground text-sm font-medium capitalize"
                                >{{ status.replace('_', ' ') }}</span
                            >
                        </label>
                    </div>
                </form>
                <DialogFooter>
                    <div class="flex justify-end gap-2">
                        <Button
                            variant="outline"
                            @click="showStatusModal = false"
                        >
                            Cancel
                        </Button>
                        <Button
                            type="submit"
                            form="status-room-form"
                            :disabled="statusForm.processing"
                        >
                            Update Status
                        </Button>
                    </div>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </div>
</template>
