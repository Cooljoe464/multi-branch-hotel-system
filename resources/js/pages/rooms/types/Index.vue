<script setup lang="ts">
import { computed, ref } from 'vue';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { ImagePlus, Layers, Pencil, Plus, Trash2 } from '@lucide/vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Dialog,
    DialogContent,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { formatCurrency } from '@/lib/format';

interface RoomType {
    id: number;
    name: string;
    code: string;
    slug: string | null;
    public_url: string | null;
    description: string | null;
    base_rate: number;
    max_occupancy: number;
    max_adults: number;
    max_children: number;
    max_infants: number;
    bed_count: number;
    bed_type: string;
    size_sqm: number | null;
    view_type: string | null;
    amenities: string[];
    is_active: boolean;
    is_public: boolean;
    sort_order: number;
    rooms_count: number;
    images: string[];
    image_urls: string[];
    available_count: number;
    effective_rate: number;
}

interface RatePlan {
    id: number;
    name: string;
    code: string;
    type: string;
    rate_multiplier: number;
    min_rate: number | null;
    max_rate: number | null;
    is_negotiable: boolean;
    room_type_id: number | null;
    room_type_name: string | null;
}

interface CopySource {
    id: number;
    name: string;
    slug: string;
}

interface CopyType {
    id: number;
    name: string;
    code: string;
    branch_id: number;
}

const props = defineProps<{
    roomTypes: RoomType[];
    ratePlans: RatePlan[];
    today?: string;
    copySources: CopySource[];
    copyTypes: CopyType[];
    bedTypes: string[];
    viewTypes: string[];
    amenityOptions: string[];
    currency: { code: string; symbol: string };
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: '/dashboard' },
            { title: 'Rooms', href: '/rooms' },
            { title: 'Room Types', href: '/room-types' },
        ],
    },
});

const page = usePage();
const permissions = computed(
    () => (page.props.auth?.permissions as string[] | undefined) ?? [],
);
const canManage = computed(() => permissions.value.includes('rooms.manage'));

const dialogOpen = ref(false);
const editing = ref<RoomType | null>(null);

const form = useForm({
    name: '',
    code: '',
    slug: '',
    description: '',
    base_rate: '',
    max_adults: 2,
    max_children: 0,
    max_infants: 0,
    bed_count: 1,
    bed_type: 'queen',
    size_sqm: '' as string | number,
    view_type: 'none',
    amenities: [] as string[],
    is_active: true,
    is_public: true,
    sort_order: 0,
});

function formatPrice(amount: number): string {
    return formatCurrency(amount, props.currency.symbol, 2);
}

function label(value: string | null): string {
    if (!value) return '—';
    return value.replace(/_/g, ' ').replace(/\b\w/g, (c) => c.toUpperCase());
}

function openCreate(): void {
    editing.value = null;
    form.clearErrors();
    form.name = '';
    form.code = '';
    form.slug = '';
    form.description = '';
    form.base_rate = '';
    form.max_adults = 2;
    form.max_children = 0;
    form.max_infants = 0;
    form.bed_count = 1;
    form.bed_type = 'queen';
    form.size_sqm = '';
    form.view_type = 'none';
    form.amenities = [];
    form.is_active = true;
    form.is_public = true;
    form.sort_order = props.roomTypes.length;
    dialogOpen.value = true;
}

function openEdit(type: RoomType): void {
    editing.value = type;
    form.clearErrors();
    form.name = type.name;
    form.code = type.code;
    form.slug = type.slug ?? '';
    form.description = type.description ?? '';
    form.base_rate = (type.base_rate / 100).toFixed(2);
    form.max_adults = type.max_adults;
    form.max_children = type.max_children;
    form.max_infants = type.max_infants;
    form.bed_count = type.bed_count;
    form.bed_type = type.bed_type;
    form.size_sqm = type.size_sqm ?? '';
    form.view_type = type.view_type ?? 'none';
    form.amenities = [...type.amenities];
    form.is_active = type.is_active;
    form.is_public = type.is_public;
    form.sort_order = type.sort_order;
    dialogOpen.value = true;
}

function submit(): void {
    const rate = Number.parseFloat(String(form.base_rate || '0'));

    form.transform((data) => ({
        name: data.name,
        code: data.code || null,
        slug: data.slug || null,
        description: data.description || null,
        base_rate: Math.round(rate * 100),
        max_adults: data.max_adults,
        max_children: data.max_children,
        max_infants: data.max_infants,
        bed_count: data.bed_count,
        bed_type: data.bed_type,
        size_sqm:
            data.size_sqm === '' || data.size_sqm === null
                ? null
                : Number(data.size_sqm),
        view_type: data.view_type === 'none' ? null : data.view_type,
        amenities: data.amenities,
        is_active: data.is_active,
        is_public: data.is_public,
        sort_order: data.sort_order,
    }));

    if (editing.value) {
        form.put(`/room-types/${editing.value.id}`, {
            preserveScroll: true,
            onSuccess: () => {
                dialogOpen.value = false;
            },
        });

        return;
    }

    form.post('/room-types', {
        preserveScroll: true,
        onSuccess: () => {
            dialogOpen.value = false;
        },
    });
}

function destroy(type: RoomType): void {
    if (type.rooms_count > 0) {
        confirm(
            `${type.name} still has ${type.rooms_count} room(s). Delete it after moving those rooms.`,
        );

        return;
    }

    if (!confirm(`Delete room type ${type.name}?`)) {
        return;
    }

    router.delete(`/room-types/${type.id}`, { preserveScroll: true });
}

const photoForm = useForm({ images: [] as File[] });
const uploadingType = ref<number | null>(null);

function uploadPhotos(type: RoomType, event: Event): void {
    const input = event.target as HTMLInputElement;
    const files = Array.from(input.files ?? []);

    if (files.length === 0) {
        return;
    }

    photoForm.images = files;
    uploadingType.value = type.id;

    photoForm.post(`/room-types/${type.id}/images`, {
        forceFormData: true,
        preserveScroll: true,
        onFinish: () => {
            uploadingType.value = null;
            input.value = '';
        },
    });
}

function removePhoto(type: RoomType, path: string): void {
    if (!confirm('Remove this photo?')) {
        return;
    }

    router.delete(`/room-types/${type.id}/images`, {
        data: { path },
        preserveScroll: true,
    });
}

const bulkPriceOpen = ref(false);
const bulkPriceForm = useForm({
    mode: 'percent' as 'percent' | 'fixed',
    value: '',
    apply_to_all: true,
});

function openBulkPrice(): void {
    bulkPriceForm.mode = 'percent';
    bulkPriceForm.value = '';
    bulkPriceForm.apply_to_all = true;
    bulkPriceForm.clearErrors();
    bulkPriceOpen.value = true;
}

function submitBulkPrice(): void {
    router.post(
        '/room-types/bulk-price',
        {
            mode: bulkPriceForm.mode,
            value: bulkPriceForm.value,
            apply_to_all: bulkPriceForm.apply_to_all,
        },
        {
            preserveScroll: true,
            onSuccess: () => {
                bulkPriceOpen.value = false;
            },
        },
    );
}

const copyOpen = ref(false);
const copySourceId = ref<number | null>(null);
const selectedCopyIds = ref<number[]>([]);
const copyRooms = ref(false);
const copyPrefix = ref('');

const sourceCopyTypes = computed(() => {
    if (copySourceId.value === null) {
        return [];
    }

    return props.copyTypes.filter(
        (type) => type.branch_id === copySourceId.value,
    );
});

function openCopy(): void {
    copySourceId.value = props.copySources[0]?.id ?? null;
    selectedCopyIds.value = [];
    copyRooms.value = false;
    copyPrefix.value = '';
    copyOpen.value = true;
}

function toggleCopyId(type: CopyType): void {
    const id = type.id;
    selectedCopyIds.value = selectedCopyIds.value.includes(id)
        ? selectedCopyIds.value.filter((value) => value !== id)
        : [...selectedCopyIds.value, id];
}

function submitCopy(): void {
    router.post(
        '/room-types/copy',
        {
            source_branch_id: copySourceId.value,
            room_type_ids: selectedCopyIds.value,
            copy_rooms: copyRooms.value,
            room_number_prefix: copyPrefix.value || null,
        },
        {
            preserveScroll: true,
            onSuccess: () => {
                copyOpen.value = false;
            },
        },
    );
}
</script>

<template>
    <Head title="Room Types" />

    <div class="p-4 md:p-6">
        <div class="mb-6 flex flex-wrap items-start justify-between gap-3">
            <div>
                <h1 class="text-foreground text-2xl font-bold">Room Types</h1>
                <p class="text-muted-foreground mt-1 text-sm">
                    Define the categories sold at this property, their capacity
                    and nightly price. Then assign room numbers to each type.
                </p>
            </div>
            <div class="flex gap-2">
                <Button variant="outline" as-child>
                    <Link href="/rooms">Back to rooms</Link>
                </Button>
                <Button v-if="canManage" @click="openCreate">
                    <Plus class="mr-1 size-4" /> Add room type
                </Button>
                <Button
                    v-if="canManage"
                    variant="outline"
                    @click="openBulkPrice"
                >
                    Percent / fixed
                </Button>
                <Button v-if="canManage" variant="outline" @click="openCopy">
                    Copy from property
                </Button>
            </div>
        </div>

        <div
            v-if="props.roomTypes.length === 0"
            class="border-border text-muted-foreground rounded-lg border border-dashed p-10 text-center text-sm"
        >
            No room types yet. Create the first one to start assigning room
            numbers.
        </div>

        <div v-else class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
            <div
                v-for="type in props.roomTypes"
                :key="type.id"
                class="bg-card border-border flex flex-col rounded-lg border p-4 shadow-sm"
            >
                <div class="mb-3 flex items-start justify-between gap-2">
                    <div>
                        <div
                            class="text-foreground flex items-center gap-2 font-semibold"
                        >
                            <Layers class="text-muted-foreground size-4" />
                            {{ type.name }}
                            <span
                                class="text-muted-foreground font-mono text-xs"
                            >
                                {{ type.code }}
                            </span>
                            <span
                                v-if="type.slug"
                                class="text-muted-foreground font-mono text-xs"
                            >
                                {{ type.slug }}
                            </span>
                            <Link
                                v-if="type.public_url"
                                :href="type.public_url"
                                class="text-primary ml-1 text-xs underline"
                            >
                                View public page
                            </Link>
                        </div>
                        <p class="text-muted-foreground mt-1 text-xs">
                            {{ type.rooms_count }} room(s) assigned
                        </p>
                    </div>
                    <div class="flex flex-col items-end gap-1">
                        <Badge
                            :class="
                                type.is_active
                                    ? 'bg-green-100 text-green-800 dark:bg-green-900 dark:text-green-300'
                                    : 'bg-muted text-muted-foreground'
                            "
                            variant="outline"
                        >
                            {{ type.is_active ? 'Active' : 'Inactive' }}
                        </Badge>
                        <Badge
                            v-if="!type.is_public"
                            class="bg-amber-100 text-amber-800 dark:bg-amber-900 dark:text-amber-300"
                            variant="outline"
                        >
                            Hidden online
                        </Badge>
                    </div>
                </div>

                <dl class="text-muted-foreground mb-3 space-y-1 text-xs">
                    <div class="flex justify-between gap-2">
                        <dt>Nightly rate</dt>
                        <dd class="text-foreground font-semibold">
                            {{ formatPrice(type.base_rate) }}
                        </dd>
                    </div>
                    <div class="flex justify-between gap-2">
                        <dt>Available tonight</dt>
                        <dd class="text-foreground font-semibold">
                            {{ type.available_count }}
                        </dd>
                    </div>
                    <div class="flex justify-between gap-2">
                        <dt>Tonight's rate</dt>
                        <dd class="text-foreground font-semibold">
                            {{ formatPrice(type.effective_rate) }}
                        </dd>
                    </div>
                    <div class="flex justify-between gap-2">
                        <dt>Capacity</dt>
                        <dd class="text-foreground">
                            {{ type.max_adults }} adult(s)
                            <template v-if="type.max_children">
                                · {{ type.max_children }} child(ren)
                            </template>
                            <template v-if="type.max_infants">
                                · {{ type.max_infants }} infant(s)
                            </template>
                        </dd>
                    </div>
                    <div class="flex justify-between gap-2">
                        <dt>Beds</dt>
                        <dd class="text-foreground">
                            {{ type.bed_count }} × {{ label(type.bed_type) }}
                        </dd>
                    </div>
                    <div
                        v-if="type.size_sqm"
                        class="flex justify-between gap-2"
                    >
                        <dt>Size</dt>
                        <dd class="text-foreground">{{ type.size_sqm }} m²</dd>
                    </div>
                    <div
                        v-if="type.view_type"
                        class="flex justify-between gap-2"
                    >
                        <dt>View</dt>
                        <dd class="text-foreground">
                            {{ label(type.view_type) }}
                        </dd>
                    </div>
                </dl>

                <div v-if="props.ratePlans.length" class="mb-3">
                    <p class="text-muted-foreground mb-1 text-xs font-medium">
                        Rate plans
                    </p>
                    <div class="flex flex-wrap gap-1">
                        <Badge
                            v-for="plan in props.ratePlans"
                            :key="plan.id"
                            variant="outline"
                        >
                            {{ plan.code }} ({{ plan.type }})
                        </Badge>
                    </div>
                </div>

                <div
                    v-if="type.image_urls.length"
                    class="mb-3 grid grid-cols-4 gap-1.5"
                >
                    <div
                        v-for="(url, index) in type.image_urls.slice(0, 4)"
                        :key="url"
                        class="group bg-muted border-border relative aspect-square overflow-hidden rounded border"
                    >
                        <img
                            :src="url"
                            :alt="`${type.name} photo ${index + 1}`"
                            class="h-full w-full object-cover"
                        />
                        <button
                            v-if="canManage"
                            type="button"
                            class="absolute top-1 right-1 rounded bg-black/60 p-1 text-white opacity-0 transition group-hover:opacity-100"
                            aria-label="Remove photo"
                            @click="removePhoto(type, type.images[index] ?? '')"
                        >
                            <Trash2 class="size-3" />
                        </button>
                    </div>
                </div>
                <div
                    v-else
                    class="text-muted-foreground mb-3 rounded border border-dashed p-3 text-center text-xs"
                >
                    No photos yet.
                </div>

                <div
                    class="mt-auto flex items-center justify-between gap-1 border-t pt-3"
                >
                    <label
                        v-if="canManage"
                        class="border-input hover:bg-accent inline-flex cursor-pointer items-center gap-1 rounded-md border px-2 py-1 text-xs font-medium"
                    >
                        <ImagePlus class="size-3.5" />
                        {{
                            uploadingType === type.id
                                ? 'Uploading…'
                                : 'Upload photos'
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
                    <div v-if="canManage" class="ml-auto flex gap-1">
                        <Button
                            variant="ghost"
                            size="sm"
                            @click="openEdit(type)"
                        >
                            <Pencil class="size-3.5" /> Edit
                        </Button>
                        <Button
                            variant="ghost"
                            size="sm"
                            class="text-destructive"
                            @click="destroy(type)"
                        >
                            <Trash2 class="size-3.5" /> Delete
                        </Button>
                    </div>
                </div>
            </div>
        </div>

        <Dialog v-model:open="dialogOpen">
            <DialogContent class="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
                <DialogHeader>
                    <DialogTitle>
                        {{ editing ? 'Edit room type' : 'Add room type' }}
                    </DialogTitle>
                </DialogHeader>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="grid gap-2 sm:col-span-2">
                        <Label for="type-name">Name</Label>
                        <Input
                            id="type-name"
                            v-model="form.name"
                            placeholder="Deluxe Suite"
                        />
                        <p
                            v-if="form.errors.name"
                            class="text-destructive text-xs"
                        >
                            {{ form.errors.name }}
                        </p>
                    </div>

                    <div class="grid gap-2">
                        <Label for="type-code">Code</Label>
                        <Input
                            id="type-code"
                            v-model="form.code"
                            placeholder="DLX"
                        />
                        <p class="text-muted-foreground text-xs">
                            Unique per property. Generated from the name when
                            blank.
                        </p>
                        <p
                            v-if="form.errors.code"
                            class="text-destructive text-xs"
                        >
                            {{ form.errors.code }}
                        </p>
                    </div>

                    <div class="grid gap-2">
                        <Label for="type-slug">Slug</Label>
                        <Input
                            id="type-slug"
                            v-model="form.slug"
                            placeholder="deluxe-suite"
                        />
                        <p class="text-muted-foreground text-xs">
                            Used in the public page URL. Generated from the name
                            when blank.
                        </p>
                        <p
                            v-if="form.errors.slug"
                            class="text-destructive text-xs"
                        >
                            {{ form.errors.slug }}
                        </p>
                    </div>

                    <div class="grid gap-2">
                        <Label for="type-price">
                            Nightly rate ({{ props.currency.code }})
                        </Label>
                        <Input
                            id="type-price"
                            v-model="form.base_rate"
                            type="number"
                            step="0.01"
                            min="0"
                            placeholder="75000.00"
                        />
                        <p
                            v-if="form.errors.base_rate"
                            class="text-destructive text-xs"
                        >
                            {{ form.errors.base_rate }}
                        </p>
                    </div>

                    <div class="grid gap-2 sm:col-span-2">
                        <Label for="type-description">Description</Label>
                        <textarea
                            id="type-description"
                            v-model="form.description"
                            rows="3"
                            class="border-input bg-background text-foreground focus-visible:ring-ring w-full rounded-md border px-3 py-2 text-sm shadow-xs outline-none focus-visible:ring-[3px]"
                            placeholder="What makes this room type distinct?"
                        />
                        <p
                            v-if="form.errors.description"
                            class="text-destructive text-xs"
                        >
                            {{ form.errors.description }}
                        </p>
                    </div>

                    <div class="grid gap-2">
                        <Label for="type-adults">Max adults</Label>
                        <Input
                            id="type-adults"
                            v-model.number="form.max_adults"
                            type="number"
                            min="1"
                            max="20"
                        />
                        <p
                            v-if="form.errors.max_adults"
                            class="text-destructive text-xs"
                        >
                            {{ form.errors.max_adults }}
                        </p>
                    </div>

                    <div class="grid gap-2">
                        <Label for="type-children">Max children</Label>
                        <Input
                            id="type-children"
                            v-model.number="form.max_children"
                            type="number"
                            min="0"
                            max="10"
                        />
                        <p
                            v-if="form.errors.max_children"
                            class="text-destructive text-xs"
                        >
                            {{ form.errors.max_children }}
                        </p>
                    </div>

                    <div class="grid gap-2">
                        <Label for="type-infants">Max infants</Label>
                        <Input
                            id="type-infants"
                            v-model.number="form.max_infants"
                            type="number"
                            min="0"
                            max="10"
                        />
                        <p
                            v-if="form.errors.max_infants"
                            class="text-destructive text-xs"
                        >
                            {{ form.errors.max_infants }}
                        </p>
                    </div>

                    <div class="grid gap-2">
                        <Label for="type-size">Size (m²)</Label>
                        <Input
                            id="type-size"
                            v-model="form.size_sqm"
                            type="number"
                            min="1"
                            placeholder="Optional"
                        />
                        <p
                            v-if="form.errors.size_sqm"
                            class="text-destructive text-xs"
                        >
                            {{ form.errors.size_sqm }}
                        </p>
                    </div>

                    <div class="grid gap-2">
                        <Label>Beds</Label>
                        <div class="flex gap-2">
                            <Input
                                v-model.number="form.bed_count"
                                type="number"
                                min="1"
                                max="10"
                                class="w-20"
                            />
                            <Select v-model="form.bed_type">
                                <SelectTrigger class="flex-1">
                                    <SelectValue placeholder="Bed type" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem
                                        v-for="bed in props.bedTypes"
                                        :key="bed"
                                        :value="bed"
                                    >
                                        {{ label(bed) }}
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                        </div>
                        <p
                            v-if="form.errors.bed_type"
                            class="text-destructive text-xs"
                        >
                            {{ form.errors.bed_type }}
                        </p>
                    </div>

                    <div class="grid gap-2">
                        <Label>View</Label>
                        <Select v-model="form.view_type">
                            <SelectTrigger class="w-full">
                                <SelectValue placeholder="Select view" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem
                                    v-for="view in props.viewTypes"
                                    :key="view"
                                    :value="view"
                                >
                                    {{ label(view) }}
                                </SelectItem>
                            </SelectContent>
                        </Select>
                    </div>

                    <div class="grid gap-2">
                        <Label for="type-sort">Display order</Label>
                        <Input
                            id="type-sort"
                            v-model.number="form.sort_order"
                            type="number"
                            min="0"
                            max="999"
                        />
                    </div>

                    <div class="grid gap-2 sm:col-span-2">
                        <Label>Amenities</Label>
                        <div class="grid grid-cols-2 gap-2 sm:grid-cols-3">
                            <label
                                v-for="amenity in props.amenityOptions"
                                :key="amenity"
                                class="flex items-center gap-2 text-sm"
                            >
                                <input
                                    v-model="form.amenities"
                                    type="checkbox"
                                    :value="amenity"
                                />
                                {{ label(amenity) }}
                            </label>
                        </div>
                        <p
                            v-if="form.errors.amenities"
                            class="text-destructive text-xs"
                        >
                            {{ form.errors.amenities }}
                        </p>
                    </div>

                    <div class="flex flex-col gap-2 sm:col-span-2">
                        <label class="flex items-center gap-2 text-sm">
                            <input v-model="form.is_active" type="checkbox" />
                            Active at this property
                        </label>
                        <label class="flex items-center gap-2 text-sm">
                            <input v-model="form.is_public" type="checkbox" />
                            Show in the public booking engine
                        </label>
                    </div>
                </div>

                <DialogFooter>
                    <Button variant="outline" @click="dialogOpen = false">
                        Cancel
                    </Button>
                    <Button :disabled="form.processing" @click="submit">
                        {{ editing ? 'Save changes' : 'Create room type' }}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <Dialog v-model:open="bulkPriceOpen">
            <DialogContent class="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>Adjust room type prices</DialogTitle>
                </DialogHeader>

                <div class="grid gap-4">
                    <div class="grid gap-2">
                        <Label for="bulk-price-mode">Adjustment</Label>
                        <Select
                            id="bulk-price-mode"
                            v-model="bulkPriceForm.mode"
                        >
                            <SelectItem value="percent"
                                >Percent (e.g. 10 = +10%)</SelectItem
                            >
                            <SelectItem value="fixed">Fixed amount</SelectItem>
                        </Select>
                    </div>
                    <div class="grid gap-2">
                        <Label for="bulk-price-value">
                            {{
                                bulkPriceForm.mode === 'percent'
                                    ? 'Percent'
                                    : 'New rate'
                            }}
                        </Label>
                        <Input
                            id="bulk-price-value"
                            v-model="bulkPriceForm.value"
                            type="number"
                            min="0"
                            step="any"
                        />
                        <p class="text-muted-foreground text-xs">
                            {{
                                bulkPriceForm.mode === 'percent'
                                    ? 'Applies to every room type at this property.'
                                    : 'Sets every room type rate to this value.'
                            }}
                        </p>
                    </div>
                    <label class="flex items-center gap-2 text-sm">
                        <input
                            v-model="bulkPriceForm.apply_to_all"
                            type="checkbox"
                        />
                        Apply to all room types
                    </label>
                    <p
                        v-if="
                            bulkPriceForm.errors.value ||
                            bulkPriceForm.errors.mode
                        "
                        class="text-destructive text-xs"
                    >
                        {{
                            bulkPriceForm.errors.value?.[0] ??
                            bulkPriceForm.errors.mode?.[0] ??
                            ''
                        }}
                    </p>
                </div>

                <DialogFooter>
                    <Button variant="outline" @click="bulkPriceOpen = false">
                        Cancel
                    </Button>
                    <Button
                        :disabled="bulkPriceForm.processing"
                        @click="submitBulkPrice"
                    >
                        Apply
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <Dialog v-model:open="copyOpen">
            <DialogContent class="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle
                        >Copy room types from another property</DialogTitle
                    >
                </DialogHeader>

                <div class="grid gap-4">
                    <div class="grid gap-2">
                        <Label for="copy-source">Source property</Label>
                        <Select id="copy-source" v-model="copySourceId">
                            <SelectItem
                                v-for="source in props.copySources"
                                :key="source.id"
                                :value="source.id"
                            >
                                {{ source.name }}
                            </SelectItem>
                        </Select>
                    </div>

                    <div v-if="sourceCopyTypes.length" class="grid gap-2">
                        <Label>Room types to copy</Label>
                        <div class="flex flex-col gap-1">
                            <label
                                v-for="type in sourceCopyTypes"
                                :key="type.id"
                                class="flex items-center gap-2 rounded border p-2 text-sm"
                            >
                                <input
                                    type="checkbox"
                                    :value="type.id"
                                    :checked="selectedCopyIds.includes(type.id)"
                                    @change="toggleCopyId(type)"
                                />
                                {{ type.name }}
                            </label>
                        </div>
                    </div>
                    <div v-else class="text-muted-foreground text-sm">
                        No room types found on the selected property.
                    </div>

                    <label class="flex items-center gap-2 text-sm">
                        <input v-model="copyRooms" type="checkbox" />
                        Copy rooms as well
                    </label>
                    <div class="grid gap-2">
                        <Label for="copy-prefix">Number prefix</Label>
                        <Input
                            id="copy-prefix"
                            v-model="copyPrefix"
                            placeholder="C"
                        />
                        <p class="text-muted-foreground text-xs">
                            Room numbers are prefixed with this value.
                        </p>
                    </div>
                </div>

                <DialogFooter>
                    <Button variant="outline" @click="copyOpen = false">
                        Cancel
                    </Button>
                    <Button
                        :disabled="selectedCopyIds.length === 0"
                        @click="submitCopy"
                    >
                        Copy
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </div>
</template>
