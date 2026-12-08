<script setup lang="ts">
import {
    BedDouble,
    LayoutDashboard,
    Sparkles,
    Users,
    Wallet,
} from '@lucide/vue';

const days = [
    'Mon 24',
    'Tue 25',
    'Wed 26',
    'Thu 27',
    'Fri 28',
    'Sat 29',
    'Sun 30',
    'Mon 01',
];

const rooms = [
    {
        number: '101',
        type: 'Standard',
        status: 'occupied',
        start: 0,
        length: 3,
    },
    {
        number: '102',
        type: 'Standard',
        status: 'available',
        start: 0,
        length: 0,
    },
    { number: '201', type: 'Deluxe', status: 'occupied', start: 1, length: 4 },
    { number: '202', type: 'Deluxe', status: 'ooo', start: 2, length: 3 },
    {
        number: '301',
        type: 'Junior suite',
        status: 'occupied',
        start: 0,
        length: 2,
    },
    {
        number: '401',
        type: 'Executive',
        status: 'available',
        start: 0,
        length: 0,
    },
    {
        number: '501',
        type: 'Presidential',
        status: 'occupied',
        start: 3,
        length: 5,
    },
];

function cellClass(room: (typeof rooms)[number], index: number): string {
    if (
        room.status === 'ooo' &&
        index >= room.start &&
        index < room.start + room.length
    ) {
        return 'bg-destructive/20';
    }

    if (
        room.status === 'occupied' &&
        index >= room.start &&
        index < room.start + room.length
    ) {
        return 'bg-palm/30';
    }

    return 'bg-line/40';
}
</script>

<template>
    <div class="relative">
        <div
            class="bg-brass-soft/70 dark:bg-brass/10 absolute -inset-8 -z-10 rounded-[2.5rem] blur-3xl"
        />

        <div
            class="border-line bg-surface overflow-hidden rounded-2xl border shadow-[0_40px_90px_-50px_rgba(15,26,23,0.55)]"
        >
            <div class="border-line flex items-center gap-2 border-b px-4 py-3">
                <span class="bg-destructive/50 size-2.5 rounded-full" />
                <span class="bg-brass/60 size-2.5 rounded-full" />
                <span class="bg-palm/60 size-2.5 rounded-full" />
                <p class="text-ink-soft ml-2 truncate text-[11px]">
                    HospitalityOS · Demo Lagos Hotel
                </p>
                <span
                    class="bg-palm/10 text-palm ml-auto hidden rounded-full px-2.5 py-1 text-[10px] font-medium sm:inline"
                >
                    Business date · 25 Nov
                </span>
            </div>

            <div class="flex">
                <aside
                    class="border-line hidden w-36 shrink-0 border-r p-3 md:block"
                >
                    <div
                        class="bg-brass-soft text-ink flex items-center gap-2 rounded-md px-2 py-1.5 text-[10px] font-medium"
                    >
                        <LayoutDashboard class="text-brass size-3.5" />
                        Front desk
                    </div>
                    <div class="text-ink-soft mt-1 space-y-0.5 text-[10px]">
                        <p
                            class="flex items-center gap-2 rounded-md px-2 py-1.5"
                        >
                            <BedDouble class="size-3.5" /> Tape chart
                        </p>
                        <p
                            class="flex items-center gap-2 rounded-md px-2 py-1.5"
                        >
                            <Users class="size-3.5" /> Arrivals
                        </p>
                        <p
                            class="flex items-center gap-2 rounded-md px-2 py-1.5"
                        >
                            <Wallet class="size-3.5" /> Folios
                        </p>
                        <p
                            class="flex items-center gap-2 rounded-md px-2 py-1.5"
                        >
                            <Sparkles class="size-3.5" /> Housekeeping
                        </p>
                    </div>
                </aside>

                <div class="min-w-0 flex-1">
                    <div
                        class="border-line flex items-center justify-between border-b px-4 py-3"
                    >
                        <div>
                            <p class="text-ink-soft text-[10px]">Front desk</p>
                            <p class="text-ink text-sm font-semibold">
                                Tape chart
                            </p>
                        </div>
                        <div class="flex gap-1.5 text-[9px]">
                            <span
                                class="bg-palm/10 text-palm rounded-full px-2 py-1"
                                >Occupied</span
                            >
                            <span
                                class="bg-brass-soft text-brass rounded-full px-2 py-1"
                                >Free</span
                            >
                            <span
                                class="bg-destructive/10 text-destructive rounded-full px-2 py-1"
                                >OOO</span
                            >
                        </div>
                    </div>

                    <div class="p-3 sm:p-4">
                        <div
                            class="text-ink-soft grid grid-cols-[52px_repeat(8,minmax(0,1fr))] items-center gap-1 text-[8px] sm:grid-cols-[64px_repeat(8,minmax(0,1fr))]"
                        >
                            <span />
                            <span
                                v-for="day in days"
                                :key="day"
                                class="truncate text-center"
                            >
                                {{ day }}
                            </span>
                        </div>

                        <div
                            v-for="room in rooms"
                            :key="room.number"
                            class="mt-1 grid grid-cols-[52px_repeat(8,minmax(0,1fr))] items-center gap-1 sm:grid-cols-[64px_repeat(8,minmax(0,1fr))]"
                        >
                            <div class="min-w-0">
                                <p class="text-ink text-[10px] font-semibold">
                                    {{ room.number }}
                                </p>
                                <p class="text-ink-soft truncate text-[8px]">
                                    {{ room.type }}
                                </p>
                            </div>
                            <div
                                v-for="(day, index) in days"
                                :key="day"
                                class="h-5 rounded-[3px] sm:h-6"
                                :class="cellClass(room, index)"
                            />
                        </div>
                    </div>
                </div>

                <aside
                    class="border-line hidden w-44 shrink-0 border-l p-3 lg:block"
                >
                    <p
                        class="text-ink text-[10px] font-semibold tracking-wider uppercase"
                    >
                        Today
                    </p>
                    <div class="mt-3 space-y-2">
                        <div class="border-line rounded-lg border p-2">
                            <p class="text-ink-soft text-[9px]">Arrivals</p>
                            <p
                                class="font-display text-ink text-xl leading-none"
                            >
                                12
                            </p>
                        </div>
                        <div class="border-line rounded-lg border p-2">
                            <p class="text-ink-soft text-[9px]">Departures</p>
                            <p
                                class="font-display text-ink text-xl leading-none"
                            >
                                7
                            </p>
                        </div>
                        <div class="border-line rounded-lg border p-2">
                            <p class="text-ink-soft text-[9px]">Occupancy</p>
                            <p
                                class="font-display text-palm text-xl leading-none"
                            >
                                84%
                            </p>
                        </div>
                    </div>
                    <div class="mt-4 space-y-1.5">
                        <p
                            class="text-ink text-[9px] font-semibold tracking-wider uppercase"
                        >
                            Next arrival
                        </p>
                        <div class="bg-brass-soft rounded-lg p-2">
                            <p class="text-ink text-[10px] font-medium">
                                A. Okafor
                            </p>
                            <p class="text-ink-soft text-[9px]">
                                Suite 301 · 14:00
                            </p>
                        </div>
                    </div>
                </aside>
            </div>
        </div>
    </div>
</template>
