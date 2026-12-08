<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import {
    Dialog,
    DialogContent,
    DialogHeader,
    DialogTitle,
    DialogFooter,
} from '@/components/ui/dialog';
import { useCan } from '@/composables/useCan';
import {
    useTapeChartDrag,
    type TapeDragSession,
    type TapeDragSource,
} from '@/composables/useTapeChartDrag';
import { useTapeChartRealtime } from '@/composables/useTapeChartRealtime';
import { formatDate, formatWeekday as formatDay } from '@/lib/dates';
import type {
    ChartRoom,
    DayAvailability,
    MoveQuote,
    ReservationData,
    RoomType,
    UnassignedReservation,
} from '@/types/tape';

interface GridBar {
    reservation: ReservationData;
    startIndex: number;
    span: number;
    checkIn: boolean;
    checkOut: boolean;
    date: string;
}

interface RoomRow {
    room: ChartRoom;
    bars: GridBar[];
    cells: Array<GridBar | null>;
}

interface ReservationOverride {
    room_id: number;
    check_in_date: string;
    check_out_date: string;
}

interface RoomOption {
    id: number;
    number: string;
    floor: string;
    wing: string;
    status: string;
    room_type: RoomType;
}

const props = defineProps<{
    rooms: RoomOption[];
    reservations: ReservationData[];
    unassignedReservations: UnassignedReservation[];
    availability: Record<string, DayAvailability>;
    chartData: ChartRoom[];
    dates: string[];
    startDate: string;
    endDate: string;
    days: number;
    quote?: MoveQuote | null;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: '/dashboard' },
            { title: 'Tape Chart', href: '/tape-chart' },
        ],
    },
});

const page = usePage();
const { can } = useCan();

const selectedReservation = ref<ReservationData | null>(null);
const showReservationModal = ref(false);

const moveTargetRoomId = ref<number | null>(null);
const moveErrors = ref<Record<string, string>>({});
const moveQuote = ref<MoveQuote | null>(props.quote ?? null);
const moveQuoteLoading = ref(false);

const moveForm = useForm();
const quoteForm = useForm({ room_id: null as number | null });

const canMove = computed(() => can('reservations.move_room'));
const dragEnabled = computed(() => canMove.value);
const branchId = computed<number | null>(
    () => page.props.branch?.current?.id ?? null,
);
const { connectionState } = useTapeChartRealtime(branchId);

const drag = useTapeChartDrag(dragEnabled);

const pendingDrop = ref<{
    session: TapeDragSession;
    overRoomId: number;
} | null>(null);

const handleDragUpdate = (
    nextSession: TapeDragSession | null,
    overRoomId: number | null,
): void => {
    if (!nextSession || overRoomId === null) {
        pendingDrop.value = null;

        return;
    }

    pendingDrop.value = { session: nextSession, overRoomId };
};

const performDrop = (
    nextSession: TapeDragSession,
    overRoomId: number,
): void => {
    const source = nextSession.source;

    if (source.kind === 'move' && source.fromRoomId === overRoomId) {
        return;
    }

    const reservation = source.reservation;
    const checkInDate = reservation.check_in_date;
    const checkOutDate = reservation.check_out_date;

    const sourceRoomTypeId =
        source.kind === 'move'
            ? (props.rooms.find((room) => room.id === source.fromRoomId)
                  ?.room_type.id ??
              source.reservation.room_type_id ??
              0)
            : (source.reservation.room_type.id ??
              source.reservation.room_type_id ??
              0);

    const targetRoom =
        props.rooms.find((room) => room.id === overRoomId) ?? null;

    if (targetRoom === null) {
        return;
    }

    if (targetRoom.room_type.id !== sourceRoomTypeId) {
        moveTargetRoomId.value = overRoomId;
        selectedReservation.value = reservation;
        moveQuote.value = null;
        moveErrors.value = {};
        showReservationModal.value = true;

        return;
    }

    patchMove(reservation, overRoomId, checkInDate, checkOutDate);
};

const patchMove = (
    reservation: ReservationData,
    roomId: number,
    checkInDate: string,
    checkOutDate: string,
    confirmRateChange = false,
    expectedTotalMinor: number | null = null,
): void => {
    setOverride(reservation.id, {
        room_id: roomId,
        check_in_date: checkInDate,
        check_out_date: checkOutDate,
    });

    moveErrors.value = {};

    moveForm
        .transform(() => ({
            room_id: roomId,
            confirm_rate_change: confirmRateChange,
            expected_total_minor: expectedTotalMinor,
        }))
        .patch(`/tape-chart/reservations/${reservation.id}`, {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => {
                clearOverride(reservation.id);
            },
            onError: (errors) => {
                moveErrors.value = errors?.room_id
                    ? { room_id: errors.room_id }
                    : {};
                clearOverride(reservation.id);
            },
        });
};

watch(
    () => pendingDrop.value,
    (value) => {
        if (value) {
            const drop = value;

            performDrop(drop.session, drop.overRoomId);

            pendingDrop.value = null;
        }
    },
    { deep: true },
);

onMounted(() => {
    drag.setListener(handleDragUpdate);
});

onUnmounted(() => {
    drag.setListener(null);
    drag.stop();
});

const sourceTypeId = (reservation: ReservationData): number => {
    for (const room of props.chartData) {
        for (const cell of room.cells) {
            const entry = cell.reservation;

            if (entry && entry.id === reservation.id) {
                return room.room_type.id;
            }
        }
    }

    if (reservation.room_type_id) {
        return reservation.room_type_id;
    }

    const unassigned = props.unassignedReservations.find(
        (entry) => entry.id === reservation.id,
    );

    if (unassigned?.room_type) {
        return unassigned.room_type.id;
    }

    return 0;
};

const submitMove = (): void => {
    const reservation = selectedReservation.value;
    const roomId = moveTargetRoomId.value;

    if (reservation === null || roomId === null) {
        return;
    }

    const targetRoom = props.rooms.find((room) => room.id === roomId);

    if (!targetRoom) {
        return;
    }

    if (targetRoom.room_type.id !== sourceTypeId(reservation)) {
        moveQuoteLoading.value = true;
        moveErrors.value = {};

        quoteForm.room_id = roomId;
        quoteForm.post(`/tape-chart/reservations/${reservation.id}/quote`, {
            preserveScroll: true,
            preserveState: true,
            onSuccess: (response) => {
                moveQuote.value = ((
                    response?.props as Record<string, unknown> | undefined
                )?.quote ?? null) as MoveQuote | null;
                moveQuoteLoading.value = false;
            },
            onError: () => {
                moveQuoteLoading.value = false;
            },
            onFinish: () => {
                moveQuoteLoading.value = false;
            },
        });

        return;
    }

    patchMove(
        reservation,
        roomId,
        reservation.check_in_date,
        reservation.check_out_date,
    );
};

const confirmRateChange = (): void => {
    const reservation = selectedReservation.value;
    const roomId = moveTargetRoomId.value;

    if (reservation === null || roomId === null) {
        return;
    }

    patchMove(
        reservation,
        roomId,
        reservation.check_in_date,
        reservation.check_out_date,
        true,
        moveQuote.value?.total_minor ?? null,
    );
};

const dateGridColumn = (index: number): string => `${index + 3} / span 1`;

const selectedSourceTypeId = computed<number>(() => {
    if (selectedReservation.value === null) {
        return 0;
    }

    return sourceTypeId(selectedReservation.value);
});

const selectedTargetRoom = computed<RoomOption | null>(() => {
    if (moveTargetRoomId.value === null) {
        return null;
    }

    return (
        props.rooms.find((room) => room.id === moveTargetRoomId.value) ?? null
    );
});

const selectedNeedsRateConfirm = computed<boolean>(
    () =>
        selectedTargetRoom.value !== null &&
        selectedTargetRoom.value.room_type.id !== selectedSourceTypeId.value,
);

const beginDrag = (event: PointerEvent, source: TapeDragSource): void => {
    drag.begin(event, source);
};

const navigate = (direction: 'prev' | 'next'): void => {
    const start = new Date(`${props.startDate}T00:00:00`);
    start.setDate(
        start.getDate() +
            (direction === 'next' ? props.days - 1 : -(props.days - 1)),
    );

    router.get(
        '/tape-chart',
        {
            start_date: start.toISOString().split('T')[0],
            days: props.days,
        },
        {
            preserveState: true,
            replace: true,
        },
    );
};

const goToToday = (): void => {
    router.get(
        '/tape-chart',
        {
            start_date: new Date().toISOString().split('T')[0],
            days: props.days,
        },
        { preserveState: true, replace: true },
    );
};

const setDays = (days: number): void => {
    router.get(
        '/tape-chart',
        { start_date: props.startDate, days },
        { preserveState: true, replace: true },
    );
};

const applyFilters = (): void => {
    router.get(
        '/tape-chart',
        {
            start_date: props.startDate,
            days: props.days,
            ...(roomTypeFilterId.value
                ? { room_type_id: Number(roomTypeFilterId.value) }
                : {}),
            ...(floorFilter.value ? { floor: floorFilter.value } : {}),
            ...(wingFilter.value ? { wing: wingFilter.value } : {}),
        },
        { preserveState: true, preserveScroll: true },
    );
};

const openReservation = (reservation: ReservationData): void => {
    selectedReservation.value = reservation;
    moveTargetRoomId.value = null;
    moveErrors.value = {};
    moveQuote.value = null;
    showReservationModal.value = true;
};

const getStatusColor = (reservation: ReservationData | null): string => {
    if (!reservation) {
        return '';
    }
    if (reservation.status === 'checked_in') {
        return 'bg-green-100 text-green-800';
    }
    if (reservation.status === 'reserved') {
        return 'bg-blue-100 text-blue-800';
    }
    return 'bg-yellow-100 text-yellow-800';
};

const getRoomStatusIndicator = (status: string): string => {
    const colors: Record<string, string> = {
        available: 'bg-green-500',
        occupied: 'bg-red-500',
        dirty: 'bg-yellow-500',
        out_of_order: 'bg-muted-foreground',
    };

    return colors[status] || 'bg-muted-foreground/50';
};

const dayOffset = (dateStr: string): number => {
    const start = new Date(`${props.startDate}T00:00:00`);
    const date = new Date(`${dateStr}T00:00:00`);

    return Math.round((date.getTime() - start.getTime()) / 86_400_000);
};

const overrides = ref<Record<number, ReservationOverride>>({});

const setOverride = (
    reservationId: number,
    override: ReservationOverride,
): void => {
    overrides.value = { ...overrides.value, [reservationId]: override };
};

const clearOverride = (reservationId: number): void => {
    const next = { ...overrides.value };
    delete next[reservationId];
    overrides.value = next;
};

const roomGridItems = (room: ChartRoom): RoomRow => {
    const bars: GridBar[] = [];
    const seen = new Set<number>();

    for (const cell of room.cells) {
        const reservation = cell.reservation;

        if (!reservation) {
            continue;
        }

        if (seen.has(reservation.id)) {
            continue;
        }

        const override = overrides.value[reservation.id];

        if (override && override.room_id !== room.id) {
            continue;
        }

        seen.add(reservation.id);

        const checkInDate =
            override?.check_in_date ?? reservation.check_in_date;
        const checkOutDate =
            override?.check_out_date ?? reservation.check_out_date;
        const startIndex = Math.max(0, dayOffset(checkInDate));
        const span = Math.max(1, dayOffset(checkOutDate) - startIndex);

        bars.push({
            reservation: override
                ? {
                      ...reservation,
                      check_in_date: checkInDate,
                      check_out_date: checkOutDate,
                  }
                : reservation,
            startIndex,
            span,
            checkIn: true,
            checkOut: true,
            date: checkInDate,
        });
    }

    bars.sort((a, b) => a.startIndex - b.startIndex);

    const cells: Array<GridBar | null> = Array.from({
        length: props.dates.length,
    }).fill(null) as Array<GridBar | null>;

    for (const bar of bars) {
        for (
            let i = bar.startIndex;
            i < Math.min(props.dates.length, bar.startIndex + bar.span);
            i++
        ) {
            cells[i] = {
                ...bar,
                checkIn: i === bar.startIndex,
                checkOut: i === bar.startIndex + bar.span - 1,
                date: props.dates[i],
            };
        }
    }

    return { room, bars, cells };
};

const roomRows = computed<RoomRow[]>(() =>
    props.chartData.map((room) => roomGridItems(room)),
);

const roomTypeFilterId = ref<string>('');
const floorFilter = ref<string>('');
const wingFilter = ref<string>('');

const visibleRooms = computed<ChartRoom[]>(() => {
    return props.chartData.filter((room) => {
        if (
            roomTypeFilterId.value &&
            room.room_type.id !== Number(roomTypeFilterId.value)
        ) {
            return false;
        }
        if (floorFilter.value && room.floor !== floorFilter.value) {
            return false;
        }
        if (wingFilter.value && room.wing !== wingFilter.value) {
            return false;
        }

        return true;
    });
});

const visibleRoomRows = computed<RoomRow[]>(() =>
    visibleRooms.value.map((room) => roomGridItems(room)),
);

const roomTypes = computed<RoomType[]>(() => {
    const types = new Map<number, RoomType>();

    for (const room of props.chartData) {
        if (!types.has(room.room_type.id)) {
            types.set(room.room_type.id, room.room_type);
        }
    }

    return [...types.values()];
});

const floors = computed<string[]>(() =>
    [
        ...new Set(
            props.chartData
                .map((room) => room.floor)
                .filter((floor): floor is string => Boolean(floor)),
        ),
    ].sort(),
);

const wings = computed<string[]>(() =>
    [
        ...new Set(
            props.chartData
                .map((room) => room.wing)
                .filter((wing): wing is string => Boolean(wing)),
        ),
    ].sort(),
);

const rowGridTemplate = computed<string>(
    () => `8rem 6rem repeat(${props.dates.length}, 84px)`,
);

const todayColumnIndex = computed<number>(() => {
    const now = new Date();
    const start = new Date(`${props.startDate}T00:00:00`);
    const today = new Date(now.getFullYear(), now.getMonth(), now.getDate());

    const diff = Math.round((today.getTime() - start.getTime()) / 86_400_000);

    return diff >= 0 && diff < props.dates.length ? diff : -1;
});

const barStyle = (bar: GridBar): Record<string, string> => ({
    gridColumn: `${bar.startIndex + 3} / span ${bar.span}`,
    minHeight: bar.span > 1 ? '26px' : '22px',
});
</script>

<template>
    <Head title="Tape Chart" />

    <div class="p-4 md:p-6">
        <div
            class="mb-6 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between"
        >
            <h1 class="text-foreground text-2xl font-bold">Tape Chart</h1>
            <div class="flex flex-wrap items-center gap-2">
                <Button variant="outline" @click="navigate('prev')"
                    >Previous</Button
                >
                <span class="text-muted-foreground text-sm">
                    {{ formatDate(startDate) }} - {{ formatDate(endDate) }}
                </span>
                <Button variant="outline" @click="navigate('next')"
                    >Next</Button
                >
                <Button variant="outline" @click="goToToday">Today</Button>
            </div>
        </div>

        <div
            class="text-foreground mb-4 flex flex-wrap items-center gap-3 text-sm sm:gap-4"
        >
            <div class="flex items-center gap-1">
                <span class="inline-block h-3 w-3 rounded bg-green-500"></span>
                <span>Available</span>
            </div>
            <div class="flex items-center gap-1">
                <span class="inline-block h-3 w-3 rounded bg-red-500"></span>
                <span>Occupied</span>
            </div>
            <div class="flex items-center gap-1">
                <span class="inline-block h-3 w-3 rounded bg-yellow-500"></span>
                <span>Dirty</span>
            </div>
            <div class="flex items-center gap-1">
                <span class="inline-block h-3 w-3 rounded bg-blue-500"></span>
                <span>Reserved</span>
            </div>
            <div class="flex items-center gap-1">
                <span class="inline-block h-3 w-3 rounded bg-green-200"></span>
                <span>Checked In</span>
            </div>
        </div>

        <section
            v-if="canMove && unassignedReservations.length > 0"
            class="mb-4"
        >
            <h2 class="text-foreground mb-2 text-lg font-semibold">
                Unassigned arrivals
            </h2>
            <div
                class="border-border flex flex-wrap gap-2 rounded-lg border p-4"
            >
                <div
                    v-for="reservation in unassignedReservations"
                    :key="reservation.id"
                    class="border-border bg-background cursor-grab touch-none rounded-md border p-3 shadow-sm select-none hover:opacity-80"
                    :class="getStatusColor(reservation)"
                    @pointerdown="
                        beginDrag($event, { kind: 'assign', reservation })
                    "
                >
                    <div class="font-medium">{{ reservation.guest_name }}</div>
                    <div class="text-muted-foreground text-xs">
                        {{ reservation.check_in_date }} →
                        {{ reservation.check_out_date }} ·
                        {{ reservation.nights }} night(s)
                    </div>
                </div>
            </div>
        </section>

        <div class="mb-4 flex flex-wrap items-end gap-2">
            <div class="grid gap-1">
                <Label for="tape-room-type">Room type</Label>
                <select
                    id="tape-room-type"
                    v-model="roomTypeFilterId"
                    @change="applyFilters"
                    class="border-input bg-background h-9 rounded-md border px-3 text-sm"
                >
                    <option value="">All types</option>
                    <option
                        v-for="type in roomTypes"
                        :key="type.id"
                        :value="String(type.id)"
                    >
                        {{ type.code }}
                    </option>
                </select>
            </div>
            <div class="grid gap-1">
                <Label for="tape-floor">Floor</Label>
                <select
                    id="tape-floor"
                    v-model="floorFilter"
                    @change="applyFilters"
                    class="border-input bg-background h-9 rounded-md border px-3 text-sm"
                >
                    <option value="">All floors</option>
                    <option v-for="floor in floors" :key="floor" :value="floor">
                        {{ floor }}
                    </option>
                </select>
            </div>
            <div class="grid gap-1">
                <Label for="tape-wing">Wing</Label>
                <select
                    id="tape-wing"
                    v-model="wingFilter"
                    @change="applyFilters"
                    class="border-input bg-background h-9 rounded-md border px-3 text-sm"
                >
                    <option value="">All wings</option>
                    <option v-for="wing in wings" :key="wing" :value="wing">
                        {{ wing }}
                    </option>
                </select>
            </div>
        </div>

        <div class="overflow-x-auto rounded-md border">
            <div class="min-w-max">
                <div
                    class="grid"
                    :style="{ gridTemplateColumns: rowGridTemplate }"
                >
                    <div
                        class="text-muted-foreground bg-muted/50 sticky left-0 z-10 h-10 border-r border-b p-2 text-left align-middle font-medium"
                        style="gridcolumn: 1 / 2"
                    >
                        Room
                    </div>
                    <div
                        class="text-muted-foreground bg-muted/50 sticky left-32 z-10 h-10 border-r border-b p-2 text-left align-middle font-medium"
                        style="gridcolumn: 2 / 3"
                    >
                        Type
                    </div>
                    <div
                        v-for="(date, index) in dates"
                        :key="date"
                        class="text-muted-foreground bg-muted/50 h-10 border-r border-b p-2 text-center align-middle font-medium"
                        :class="{
                            'bg-primary/15 text-foreground':
                                index === todayColumnIndex,
                        }"
                        :style="{ gridColumn: dateGridColumn(index) }"
                    >
                        {{ formatDay(date) }}
                    </div>
                </div>

                <div
                    v-for="row in visibleRoomRows"
                    :key="row.room.id"
                    class="grid border-b"
                    :style="{ gridTemplateColumns: rowGridTemplate }"
                >
                    <div
                        class="border-border bg-background sticky left-0 z-10 border-r p-2 align-middle whitespace-nowrap"
                        style="gridcolumn: 1 / 2"
                        :data-tape-room-id="String(row.room.id)"
                    >
                        <div class="flex items-center gap-2">
                            <span
                                class="h-2 w-2 rounded-full"
                                :class="getRoomStatusIndicator(row.room.status)"
                            ></span>
                            <span class="text-foreground font-medium">{{
                                row.room.number
                            }}</span>
                        </div>
                        <div class="text-muted-foreground text-xs">
                            Floor {{ row.room.floor
                            }}{{ row.room.wing ? ` - ${row.room.wing}` : '' }}
                        </div>
                    </div>

                    <div
                        class="text-muted-foreground border-r p-2 align-middle text-sm whitespace-nowrap"
                        style="gridcolumn: 2 / 3"
                    >
                        {{ row.room.room_type.code }}
                    </div>

                    <template
                        v-for="(cell, index) in row.cells"
                        :key="cell ? cell.reservation.id : `cell-${index}`"
                    >
                        <div
                            v-if="cell"
                            class="border-border bg-background cursor-pointer p-1 text-xs hover:opacity-80"
                            :class="[
                                getStatusColor(cell.reservation),
                                { 'bg-primary/10': index === todayColumnIndex },
                            ]"
                            :style="barStyle(cell)"
                            :data-reservation-id="String(cell.reservation.id)"
                            @pointerdown="
                                beginDrag($event, {
                                    kind: 'move',
                                    reservation: cell.reservation,
                                    fromRoomId: row.room.id,
                                })
                            "
                            @click.stop="openReservation(cell.reservation)"
                        >
                            <div class="truncate font-medium">
                                {{ cell.checkIn ? '→ ' : ''
                                }}{{ cell.reservation.guest_name }}
                            </div>
                            <div
                                v-if="cell.checkOut"
                                class="text-muted-foreground"
                            >
                                ←
                            </div>
                        </div>
                        <div
                            v-else
                            class="border-border bg-background p-1"
                            :style="{ gridColumn: dateGridColumn(index) }"
                        ></div>
                    </template>
                </div>

                <div
                    class="grid border-t"
                    :style="{ gridTemplateColumns: rowGridTemplate }"
                >
                    <div
                        class="border-border bg-background p-2"
                        style="gridcolumn: 1 / 2"
                    ></div>
                    <div
                        class="border-border bg-background p-2"
                        style="gridcolumn: 2 / 3"
                    ></div>
                    <div
                        v-for="(date, index) in dates"
                        :key="date"
                        class="border-border bg-background p-2 text-center text-xs"
                        :style="{ gridColumn: dateGridColumn(index) }"
                    >
                        {{ availability[date]?.available ?? 0 }}/{{
                            availability[date]?.total_rooms ?? 0
                        }}
                        available
                    </div>
                </div>
            </div>
        </div>

        <div
            v-if="drag.session.value"
            class="bg-primary/10 pointer-events-none fixed z-50 rounded border p-2 text-xs shadow-lg"
            :style="{
                left: `${drag.session.value.x}px`,
                top: `${drag.session.value.y}px`,
            }"
        >
            {{ drag.session.value.source.reservation.guest_name }}
        </div>
    </div>

    <Dialog
        v-if="showReservationModal && selectedReservation"
        @close="showReservationModal = false"
    >
        <DialogContent>
            <DialogHeader>
                <DialogTitle>{{ selectedReservation.guest_name }}</DialogTitle>
            </DialogHeader>
            <div class="space-y-1">
                <p class="text-muted-foreground text-sm">
                    Confirmation: {{ selectedReservation.confirmation_number }}
                </p>
                <p class="text-muted-foreground text-sm">
                    Status: {{ selectedReservation.status }}
                </p>
                <p class="text-muted-foreground text-sm">
                    Check-in:
                    {{ formatDate(selectedReservation.check_in_date) }}
                </p>
                <p class="text-muted-foreground text-sm">
                    Check-out:
                    {{ formatDate(selectedReservation.check_out_date) }}
                </p>
            </div>
            <div v-if="canMove" class="grid gap-2">
                <div class="grid gap-2">
                    <Label>Move to room</Label>
                    <select
                        v-model.number="moveTargetRoomId"
                        class="border-input bg-background h-9 w-full rounded-md border px-3 text-sm"
                    >
                        <option :value="null" disabled>Select a room</option>
                        <option
                            v-for="room in rooms"
                            :key="room.id"
                            :value="room.id"
                        >
                            {{ room.number }} · {{ room.room_type.code }}
                        </option>
                    </select>
                </div>
                <div
                    v-if="moveQuote && selectedNeedsRateConfirm"
                    class="border-border rounded-md border p-3 text-sm"
                >
                    <p class="text-muted-foreground">New total</p>
                    <p class="text-foreground font-medium">
                        {{ moveQuote.currency }}
                        {{ moveQuote.total_minor / 100 }}
                    </p>
                </div>
                <p v-if="moveErrors.room_id" class="text-destructive text-xs">
                    {{ moveErrors.room_id }}
                </p>
                <DialogFooter>
                    <div class="flex gap-2">
                        <Button
                            variant="outline"
                            @click="showReservationModal = false"
                            >Close</Button
                        >
                        <Button
                            v-if="selectedNeedsRateConfirm"
                            :disabled="moveForm.processing || moveQuoteLoading"
                            @click="confirmRateChange"
                        >
                            {{
                                moveQuoteLoading
                                    ? 'Quoting…'
                                    : moveForm.processing
                                      ? 'Saving…'
                                      : 'Confirm rate change & move'
                            }}
                        </Button>
                        <Button
                            v-else
                            :disabled="moveForm.processing || moveQuoteLoading"
                            @click="submitMove"
                        >
                            {{
                                moveForm.processing
                                    ? 'Saving…'
                                    : moveQuoteLoading
                                      ? 'Quoting…'
                                      : 'Move'
                            }}
                        </Button>
                    </div>
                </DialogFooter>
            </div>
        </DialogContent>
    </Dialog>
</template>
