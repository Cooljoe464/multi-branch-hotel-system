<script setup lang="ts">
import { ref, computed, watch, onMounted } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import { Button } from '@/components/ui/button';
import { useCurrency } from '@/composables/useCurrency';
import { formatCurrency as formatCurrencyRaw } from '@/lib/format';
import DatePicker from '@/components/ui/date-picker/DatePicker.vue';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Card,
    CardHeader,
    CardTitle,
    CardDescription,
    CardContent,
    CardFooter,
} from '@/components/ui/card';
import { Badge } from '@/components/ui/badge';
import {
    Dialog,
    DialogContent,
    DialogHeader,
    DialogTitle,
    DialogDescription,
} from '@/components/ui/dialog';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import LocaleSwitcher from '@/components/LocaleSwitcher.vue';
import { t, initLocale } from '@/lib/locale';
import { newIdempotencyKey } from '@/lib/idempotency';
import {
    ArrowLeft,
    ArrowRight,
    CheckCircle2,
    BedDouble,
    Users,
    Loader2,
    Wifi,
    Tv,
    Wine,
    Snowflake,
    Lock,
    SunMedium,
    ShieldCheck,
    CreditCard,
    Plus,
    Minus,
    Image as ImageIcon,
    AlertCircle,
    Calendar,
    Hotel,
    Sparkles,
} from '@lucide/vue';

interface Branch {
    id: number;
    name: string;
    city: string;
    country: string;
    currency_symbol: string;
    room_types: RoomType[];
}

interface RoomType {
    room_type_id: number;
    id: number;
    name: string;
    code: string;
    slug?: string | null;
    public_url?: string | null;
    description: string;
    base_rate: number;
    max_occupancy: number;
    bed_count: number;
    bed_type: string;
    amenities: string[];
    images?: string[];
    available_count?: number;
    total_rate?: number;
}

interface HotspotTier {
    id: number;
    name: string;
    code: string;
    price_minor: number;
    rate_down_kbps: number;
    device_limit: number;
}

interface RoomOccupant {
    roomIndex: number;
    roomTypeName: string;
    sameAsLead: boolean;
    guestName: string;
}

interface Prefill {
    branch_id?: number | null;
    room_type_id?: number | null;
    check_in?: string | null;
    check_out?: string | null;
    adults?: number | null;
    children?: number | null;
}

const props = defineProps<{
    branches: Branch[];
    defaultLocale?: string;
    prefill?: Prefill;
}>();

initLocale(props.defaultLocale);

const step = ref(1);
const selectedBranch = ref<number | null>(null);
const checkIn = ref('');
const checkOut = ref('');
const adults = ref(2);
const children = ref(0);

// Query-string prefill (?branch_id=&room_type_id=&check_in=&check_out=&adults=&children=)
if (props.prefill?.branch_id) {
    selectedBranch.value = props.prefill.branch_id;
}
if (props.prefill?.check_in) {
    checkIn.value = props.prefill.check_in;
}
if (props.prefill?.check_out) {
    checkOut.value = props.prefill.check_out;
}
if (props.prefill?.adults) {
    adults.value = props.prefill.adults;
}
if (props.prefill?.children) {
    children.value = props.prefill.children;
}

const isSearching = ref(false);
const searchError = ref('');
const submissionError = ref('');
const isSubmitting = ref(false);
const isRedirectingToPayment = ref(false);
const bookingComplete = ref(false);
const confirmationNumber = ref('');

const searchResults = ref<{
    room_types: RoomType[];
    nights: number;
    hotspot_tiers?: HotspotTier[];
} | null>(null);

// Multi-room quantity cart: room_type_id -> quantity
const roomQuantities = ref<Record<number, number>>({});
const selectedHotspotTier = ref<number | null>(null);
const selectedPaymentGateway = ref<'paystack' | 'flutterwave'>('paystack');
const termsAgreed = ref(false);

const guestInfo = ref({
    first_name: '',
    last_name: '',
    email: '',
    phone: '',
    special_requests: [] as string[],
});

const roomOccupants = ref<RoomOccupant[]>([]);
const previewGallery = ref<{ roomName: string; images: string[] } | null>(null);

const today = new Date().toISOString().split('T')[0];

const selectedBranchObj = computed(
    () => props.branches.find((b) => b.id === selectedBranch.value) ?? null,
);

const { symbol: branchSymbol } = useCurrency();
const currencySymbol = computed(
    () => selectedBranchObj.value?.currency_symbol || branchSymbol.value,
);

const formatCurrency = (
    amount: number,
    symbol: string = currencySymbol.value,
) => formatCurrencyRaw(amount, symbol);

const canProceedStep1 = computed(() => {
    return Boolean(
        selectedBranch.value &&
        checkIn.value &&
        checkOut.value &&
        adults.value > 0,
    );
});

const canProceedStep3 = computed(() => {
    return Boolean(
        guestInfo.value.first_name &&
        guestInfo.value.last_name &&
        guestInfo.value.email,
    );
});

// Multi-room Cart computations
const totalSelectedRooms = computed(() => {
    return Object.values(roomQuantities.value).reduce(
        (sum, qty) => sum + qty,
        0,
    );
});

const selectedRoomTypesList = computed(() => {
    if (!searchResults.value?.room_types) return [];
    return searchResults.value.room_types
        .filter((rt) => {
            const id = rt.room_type_id ?? rt.id;
            return (roomQuantities.value[id] ?? 0) > 0;
        })
        .map((rt) => ({
            roomType: rt,
            quantity: roomQuantities.value[rt.room_type_id ?? rt.id],
        }));
});

const subtotalRoomCharges = computed(() => {
    return selectedRoomTypesList.value.reduce((total, item) => {
        const rate =
            item.roomType.total_rate ??
            item.roomType.base_rate * (searchResults.value?.nights ?? 1);
        return total + rate * item.quantity;
    }, 0);
});

const selectedHotspotPrice = computed(() => {
    if (!selectedHotspotTier.value || !searchResults.value?.hotspot_tiers)
        return 0;
    const tier = searchResults.value.hotspot_tiers.find(
        (t) => t.id === selectedHotspotTier.value,
    );
    return tier?.price_minor ?? 0;
});

const taxEstimated = computed(() => {
    // 7.5% Hospitality & VAT
    return Math.round(subtotalRoomCharges.value * 0.075);
});

const grandTotal = computed(() => {
    return (
        subtotalRoomCharges.value +
        taxEstimated.value +
        selectedHotspotPrice.value
    );
});

// Sync Room Occupants whenever room selections change
watch(
    selectedRoomTypesList,
    (list) => {
        const nextOccupants: RoomOccupant[] = [];
        let roomIdx = 1;
        for (const item of list) {
            for (let q = 0; q < item.quantity; q++) {
                const existing = roomOccupants.value[roomIdx - 1];
                nextOccupants.push({
                    roomIndex: roomIdx,
                    roomTypeName: item.roomType.name,
                    sameAsLead: existing ? existing.sameAsLead : roomIdx === 1,
                    guestName: existing
                        ? existing.guestName
                        : roomIdx === 1
                          ? `${guestInfo.value.first_name} ${guestInfo.value.last_name}`.trim()
                          : '',
                });
                roomIdx++;
            }
        }
        roomOccupants.value = nextOccupants;
    },
    { immediate: true, deep: true },
);

function getRoomQuantity(roomType: RoomType): number {
    const id = roomType.room_type_id ?? roomType.id;
    return roomQuantities.value[id] || 0;
}

function updateRoomQuantity(roomType: RoomType, delta: number) {
    const id = roomType.room_type_id ?? roomType.id;
    const current = roomQuantities.value[id] || 0;
    const maxAvailable = roomType.available_count ?? 99;
    const next = Math.max(0, Math.min(maxAvailable, current + delta));

    if (next === 0) {
        delete roomQuantities.value[id];
    } else {
        roomQuantities.value[id] = next;
    }
}

const amenityIconMap: Record<string, any> = {
    wifi: Wifi,
    tv: Tv,
    minibar: Wine,
    air_conditioning: Snowflake,
    safe: Lock,
    balcony: SunMedium,
};

function getAmenityIcon(amenity: string) {
    return amenityIconMap[amenity.toLowerCase()] || CheckCircle2;
}

const commonSpecialRequests = [
    'Quiet Room',
    'High Floor',
    'Late Check-in (after 8 PM)',
    'Early Check-in',
    'Extra Pillows',
    'Airport Transfer Inquiry',
];

function toggleSpecialRequest(request: string) {
    const idx = guestInfo.value.special_requests.indexOf(request);
    if (idx >= 0) {
        guestInfo.value.special_requests.splice(idx, 1);
    } else {
        guestInfo.value.special_requests.push(request);
    }
}

function openGalleryModal(roomType: RoomType) {
    if (roomType.images && roomType.images.length > 0) {
        previewGallery.value = {
            roomName: roomType.name,
            images: roomType.images,
        };
    }
}

const searchAvailability = async () => {
    if (!selectedBranchObj.value) return;

    isSearching.value = true;
    searchError.value = '';

    try {
        const response = await fetch('/book/search', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN':
                    document
                        .querySelector('meta[name="csrf-token"]')
                        ?.getAttribute('content') || '',
                'X-Idempotency-Key': newIdempotencyKey(),
            },
            body: JSON.stringify({
                branch_id: selectedBranchObj.value.id,
                check_in: checkIn.value,
                check_out: checkOut.value,
                adults: adults.value,
                children: children.value,
            }),
        });

        const data = (await response.json()) as {
            message?: string;
            errors?: Record<string, string[]>;
        } & Partial<{
            room_types: RoomType[];
            nights: number;
            hotspot_tiers: HotspotTier[];
        }>;

        if (!response.ok) {
            const firstError = data.errors
                ? Object.values(data.errors)[0]?.[0]
                : null;

            searchError.value =
                data.message ||
                firstError ||
                'Unable to fetch availability for the selected dates.';
            return;
        }

        const result = data as {
            room_types: RoomType[];
            nights: number;
            hotspot_tiers?: HotspotTier[];
        };

        searchResults.value = result;

        // Query prefill: preselect the requested room type when available.
        const prefillRoomTypeId = props.prefill?.room_type_id ?? null;
        if (prefillRoomTypeId !== null) {
            const prefillId = prefillRoomTypeId;
            const prefillAvailable = result.room_types?.some(
                (rt) => (rt.room_type_id ?? rt.id) === prefillId,
            );

            if (prefillAvailable) {
                roomQuantities.value[prefillId] = 1;
            } else if (
                totalSelectedRooms.value === 0 &&
                result.room_types?.length > 0
            ) {
                const first = result.room_types[0];
                roomQuantities.value[first.room_type_id ?? first.id] = 1;
            }
        } else if (
            totalSelectedRooms.value === 0 &&
            result.room_types?.length > 0
        ) {
            // Default pick: 1 room of the first available room type if cart is empty
            const first = result.room_types[0];
            const id = first.room_type_id ?? first.id;
            roomQuantities.value[id] = 1;
        }

        step.value = 2;
    } catch {
        searchError.value =
            'A network error occurred while searching. Please try again.';
    } finally {
        isSearching.value = false;
    }
};

// Query prefill: search automatically once branch and stay dates are set.
onMounted(() => {
    if (checkIn.value && checkOut.value && selectedBranch.value) {
        searchAvailability();
    }
});

const submitBooking = async () => {
    if (!selectedBranchObj.value || totalSelectedRooms.value === 0) return;

    isSubmitting.value = true;
    submissionError.value = '';

    const roomsPayload: Array<{
        room_type_id: number;
        adults: number;
        children: number;
        guest_name: string;
    }> = [];

    let occupantIndex = 0;
    for (const item of selectedRoomTypesList.value) {
        for (let q = 0; q < item.quantity; q++) {
            const occupant = roomOccupants.value[occupantIndex];
            const occupantName =
                occupant?.sameAsLead || !occupant?.guestName
                    ? `${guestInfo.value.first_name} ${guestInfo.value.last_name}`.trim()
                    : occupant.guestName;

            roomsPayload.push({
                room_type_id: item.roomType.room_type_id ?? item.roomType.id,
                adults: Math.max(
                    1,
                    Math.floor(adults.value / totalSelectedRooms.value),
                ),
                children: Math.floor(children.value / totalSelectedRooms.value),
                guest_name: occupantName,
            });
            occupantIndex++;
        }
    }

    try {
        const response = await fetch('/book', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN':
                    document
                        .querySelector('meta[name="csrf-token"]')
                        ?.getAttribute('content') || '',
                'X-Idempotency-Key': newIdempotencyKey(),
            },
            body: JSON.stringify({
                branch_id: selectedBranchObj.value.id,
                rooms: roomsPayload,
                check_in: checkIn.value,
                check_out: checkOut.value,
                adults: adults.value,
                children: children.value,
                hotspot_tier_id: selectedHotspotTier.value,
                payment_gateway: selectedPaymentGateway.value,
                ...guestInfo.value,
            }),
        });

        const data = (await response.json()) as {
            message?: string;
            errors?: Record<string, string[]>;
            reservation?: { confirmation_number?: string };
            payment?: { authorization_url?: string };
        };

        if (!response.ok) {
            const firstError = data.errors
                ? Object.values(data.errors)[0]?.[0]
                : null;

            submissionError.value =
                data.message ||
                firstError ||
                'Booking submission failed. Please review your details and try again.';
            return;
        }

        confirmationNumber.value = data.reservation?.confirmation_number ?? '';

        if (data.payment?.authorization_url) {
            isRedirectingToPayment.value = true;
            window.location.href = data.payment.authorization_url;
            return;
        }

        bookingComplete.value = true;
    } catch {
        submissionError.value =
            'A network error occurred while submitting your reservation. Please try again.';
    } finally {
        isSubmitting.value = false;
    }
};

const goBack = () => {
    if (step.value > 1) {
        step.value--;
    }
};

const jumpToStep = (targetStep: number) => {
    if (targetStep < step.value) {
        step.value = targetStep;
    }
};
</script>

<template>
    <Head :title="t('booking.title')" />

    <div class="bg-muted/30 min-h-screen pb-24 md:pb-32">
        <!-- Header -->
        <header
            class="bg-background border-border bg-background/95 sticky top-0 z-30 border-b shadow-xs backdrop-blur-sm"
        >
            <div
                class="mx-auto flex max-w-6xl items-center justify-between px-4 py-4 sm:py-5"
            >
                <div class="flex items-center gap-3">
                    <div
                        class="bg-primary text-primary-foreground flex h-10 w-10 items-center justify-center rounded-xl shadow-xs"
                    >
                        <AppLogoIcon class="size-6 fill-current" />
                    </div>
                    <div>
                        <h1
                            class="text-foreground text-xl font-bold tracking-tight sm:text-2xl"
                        >
                            {{ t('booking.heading') }}
                        </h1>
                        <p class="text-muted-foreground text-xs">
                            {{
                                selectedBranchObj
                                    ? selectedBranchObj.name
                                    : t('booking.tagline')
                            }}
                        </p>
                    </div>
                </div>
                <LocaleSwitcher />
            </div>
        </header>

        <main class="mx-auto max-w-6xl px-4 py-6 sm:py-8">
            <!-- Progress Stepper -->
            <nav aria-label="Booking Progress" class="mx-auto mb-8 max-w-xl">
                <!-- Desktop Stepper -->
                <div class="hidden items-center justify-between sm:flex">
                    <div v-for="s in 4" :key="s" class="flex items-center">
                        <button
                            type="button"
                            :disabled="step < s"
                            @click="jumpToStep(s)"
                            class="flex h-9 w-9 items-center justify-center rounded-full text-sm font-semibold transition-all duration-200"
                            :class="[
                                step === s
                                    ? 'bg-primary text-primary-foreground ring-primary/20 shadow-md ring-4'
                                    : step > s
                                      ? 'bg-primary text-primary-foreground cursor-pointer hover:opacity-90'
                                      : 'bg-muted text-muted-foreground cursor-not-allowed',
                            ]"
                            :aria-current="step === s ? 'step' : undefined"
                        >
                            <CheckCircle2 v-if="step > s" class="size-4" />
                            <span v-else>{{ s }}</span>
                        </button>
                        <div
                            v-if="s < 4"
                            class="mx-2 h-0.5 w-16 rounded-full transition-colors duration-300 sm:w-24"
                            :class="step > s ? 'bg-primary' : 'bg-border'"
                        ></div>
                    </div>
                </div>
                <div
                    class="text-muted-foreground mt-3 hidden justify-between px-1 text-xs font-medium sm:flex"
                >
                    <span
                        :class="
                            step >= 1 ? 'text-foreground font-semibold' : ''
                        "
                        >{{ t('booking.steps.dates') }}</span
                    >
                    <span
                        :class="
                            step >= 2 ? 'text-foreground font-semibold' : ''
                        "
                        >{{ t('booking.steps.room') }}</span
                    >
                    <span
                        :class="
                            step >= 3 ? 'text-foreground font-semibold' : ''
                        "
                        >{{ t('booking.steps.guest') }}</span
                    >
                    <span
                        :class="
                            step >= 4 ? 'text-foreground font-semibold' : ''
                        "
                        >{{ t('booking.steps.confirm') }}</span
                    >
                </div>

                <!-- Mobile Compact Progress Indicator -->
                <div class="flex flex-col gap-2 sm:hidden">
                    <div
                        class="flex items-center justify-between text-xs font-medium"
                    >
                        <span class="text-primary font-semibold">
                            Step {{ step }} of 4:
                            <span v-if="step === 1">{{
                                t('booking.steps.dates')
                            }}</span>
                            <span v-else-if="step === 2">{{
                                t('booking.steps.room')
                            }}</span>
                            <span v-else-if="step === 3">{{
                                t('booking.steps.guest')
                            }}</span>
                            <span v-else>{{ t('booking.steps.confirm') }}</span>
                        </span>
                        <span class="text-muted-foreground"
                            >{{ Math.round((step / 4) * 100) }}% Completed</span
                        >
                    </div>
                    <div
                        class="bg-muted h-1.5 w-full overflow-hidden rounded-full"
                    >
                        <div
                            class="bg-primary h-full rounded-full transition-all duration-300"
                            :style="{ width: `${(step / 4) * 100}%` }"
                        ></div>
                    </div>
                </div>
            </nav>

            <!-- Booking Complete State -->
            <Card
                v-if="bookingComplete"
                class="border-border mx-auto max-w-lg py-8 text-center shadow-lg"
            >
                <CardContent class="pt-6">
                    <div
                        class="mx-auto mb-6 flex h-16 w-16 items-center justify-center rounded-full bg-emerald-100 text-emerald-600 dark:bg-emerald-950/50 dark:text-emerald-400"
                    >
                        <CheckCircle2 class="h-10 w-10" />
                    </div>
                    <h2 class="text-foreground mb-2 text-2xl font-bold">
                        {{ t('booking.confirmed_title') }}
                    </h2>
                    <p class="text-muted-foreground mb-4 text-sm">
                        {{ t('booking.confirmed_body') }}
                    </p>
                    <div
                        class="bg-muted border-border text-foreground mb-6 inline-block rounded-xl border px-5 py-2.5 font-mono text-2xl font-bold tracking-widest shadow-inner"
                    >
                        {{ confirmationNumber }}
                    </div>
                    <p class="text-muted-foreground mb-8 text-sm">
                        {{ t('booking.confirmed_saved') }}
                        <span class="text-foreground font-semibold">{{
                            guestInfo.email
                        }}</span>
                    </p>
                    <Button as-child size="lg" class="w-full">
                        <Link :href="`/guest/folio/${confirmationNumber}`">
                            {{ t('common.view_your_folio') }}
                        </Link>
                    </Button>
                </CardContent>
            </Card>

            <!-- Step 1: Select Branch & Dates -->
            <div v-else-if="step === 1" class="mx-auto max-w-2xl">
                <Card class="border-border shadow-sm">
                    <CardHeader>
                        <CardTitle class="text-xl">
                            {{ t('booking.select_title') }}
                        </CardTitle>
                        <CardDescription>
                            {{ t('booking.select_description') }}
                        </CardDescription>
                    </CardHeader>

                    <CardContent class="space-y-5">
                        <div
                            v-if="searchError"
                            class="border-destructive/20 bg-destructive/10 text-destructive flex items-center gap-3 rounded-lg border p-4 text-sm"
                            role="alert"
                        >
                            <AlertCircle class="size-5 shrink-0" />
                            <span>{{ searchError }}</span>
                        </div>

                        <div class="space-y-2">
                            <Label for="property-select">{{
                                t('booking.property')
                            }}</Label>
                            <Select
                                id="property-select"
                                v-model="selectedBranch"
                                :aria-label="t('booking.property_aria')"
                            >
                                <SelectTrigger class="h-11 w-full">
                                    <SelectValue
                                        :placeholder="
                                            t('booking.property_placeholder')
                                        "
                                    />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem
                                        v-for="b in branches"
                                        :key="b.id"
                                        :value="b.id"
                                    >
                                        {{ b.name }} ({{ b.city }},
                                        {{ b.country }})
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                        </div>

                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <div class="space-y-2">
                                <Label for="check_in">{{
                                    t('booking.check_in')
                                }}</Label>
                                <DatePicker
                                    id="check_in"
                                    v-model="checkIn"
                                    :min-date="today"
                                    class="w-full"
                                />
                            </div>
                            <div class="space-y-2">
                                <Label for="check_out">{{
                                    t('booking.check_out')
                                }}</Label>
                                <DatePicker
                                    id="check_out"
                                    v-model="checkOut"
                                    :min-date="checkIn || today"
                                    class="w-full"
                                />
                            </div>
                        </div>

                        <div class="grid grid-cols-2 gap-4">
                            <div class="space-y-2">
                                <Label>{{ t('booking.adults') }}</Label>
                                <Select
                                    v-model="adults"
                                    :aria-label="t('booking.adults_aria')"
                                >
                                    <SelectTrigger class="h-11 w-full">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem
                                            v-for="n in 10"
                                            :key="n"
                                            :value="n"
                                        >
                                            {{ t('common.adult_count', { n }) }}
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                            </div>
                            <div class="space-y-2">
                                <Label>{{ t('booking.children') }}</Label>
                                <Select
                                    v-model="children"
                                    :aria-label="t('booking.children_aria')"
                                >
                                    <SelectTrigger class="h-11 w-full">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem
                                            v-for="n in 6"
                                            :key="n"
                                            :value="n - 1"
                                        >
                                            {{
                                                t('common.children_count', {
                                                    n: n - 1,
                                                })
                                            }}
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                            </div>
                        </div>
                    </CardContent>

                    <CardFooter class="flex justify-end pt-2">
                        <Button
                            size="lg"
                            :disabled="!canProceedStep1 || isSearching"
                            class="w-full min-w-36 sm:w-auto"
                            @click="searchAvailability"
                        >
                            <Loader2
                                v-if="isSearching"
                                class="mr-2 h-4 w-4 animate-spin"
                            />
                            <span>{{
                                isSearching
                                    ? 'Checking availability...'
                                    : t('booking.search')
                            }}</span>
                        </Button>
                    </CardFooter>
                </Card>
            </div>

            <!-- Step 2: Multi-Room Selection & Cart -->
            <div v-else-if="step === 2" class="mx-auto max-w-5xl space-y-6">
                <div class="flex items-center justify-between">
                    <Button
                        variant="ghost"
                        size="sm"
                        @click="goBack"
                        class="text-muted-foreground hover:text-foreground h-10 gap-1.5 px-3"
                    >
                        <ArrowLeft class="size-4" /> {{ t('common.back') }}
                    </Button>
                    <div class="text-right">
                        <h2 class="text-foreground text-xl font-bold">
                            {{
                                t('booking.rooms_title', {
                                    nights: searchResults?.nights ?? 0,
                                })
                            }}
                        </h2>
                        <p class="text-muted-foreground text-xs">
                            Select quantity for one or more room types
                        </p>
                    </div>
                </div>

                <!-- Empty State -->
                <Card
                    v-if="
                        searchResults && searchResults.room_types.length === 0
                    "
                    class="border-border p-8 text-center"
                >
                    <div
                        class="bg-muted text-muted-foreground mx-auto mb-4 flex h-14 w-14 items-center justify-center rounded-full"
                    >
                        <Hotel class="size-7" />
                    </div>
                    <h3 class="text-foreground text-lg font-bold">
                        No rooms available for these dates
                    </h3>
                    <p
                        class="text-muted-foreground mx-auto mt-1 max-w-md text-sm"
                    >
                        All rooms are fully booked for the selected period. Try
                        adjusting your dates or checking another branch.
                    </p>
                    <Button variant="outline" class="mt-6" @click="step = 1">
                        Modify Dates
                    </Button>
                </Card>

                <!-- Room Types List with Responsive Split Cards & Media -->
                <div v-else class="grid gap-5">
                    <Card
                        v-for="roomType in searchResults?.room_types"
                        :key="roomType.id"
                        class="border-border overflow-hidden shadow-xs transition-all duration-200 hover:shadow-md"
                        :class="
                            getRoomQuantity(roomType) > 0
                                ? 'ring-primary/40 border-primary/40 bg-card ring-2'
                                : 'bg-card'
                        "
                    >
                        <div class="grid grid-cols-1 md:grid-cols-12">
                            <!-- Visual Merchandising Container (Aspect-ratio locked) -->
                            <div
                                class="bg-muted/50 border-border relative flex min-h-[180px] items-center justify-center overflow-hidden border-b md:col-span-4 md:min-h-full md:border-r md:border-b-0"
                            >
                                <!-- Real Image if present -->
                                <img
                                    v-if="
                                        roomType.images &&
                                        roomType.images.length > 0
                                    "
                                    :src="roomType.images[0]"
                                    :alt="roomType.name"
                                    class="h-full w-full object-cover transition-transform duration-300 hover:scale-105"
                                />

                                <!-- Branded SVG Architectural Fallback -->
                                <div
                                    v-else
                                    class="text-muted-foreground flex flex-col items-center justify-center p-6 text-center select-none"
                                >
                                    <div
                                        class="bg-primary/10 text-primary mb-2 flex size-12 items-center justify-center rounded-xl"
                                    >
                                        <BedDouble class="size-6" />
                                    </div>
                                    <span
                                        class="text-foreground/80 text-xs font-semibold"
                                        >{{ roomType.name }}</span
                                    >
                                    <span
                                        class="text-muted-foreground mt-0.5 text-[11px]"
                                        >HospitalityOS Standard</span
                                    >
                                </div>

                                <!-- Photo Gallery Pill Trigger -->
                                <button
                                    v-if="
                                        roomType.images &&
                                        roomType.images.length > 0
                                    "
                                    type="button"
                                    @click="openGalleryModal(roomType)"
                                    class="bg-background/90 text-foreground hover:bg-background absolute right-2.5 bottom-2.5 inline-flex items-center gap-1.5 rounded-md px-2.5 py-1 text-xs font-medium shadow-xs backdrop-blur-md transition-colors"
                                >
                                    <ImageIcon class="text-primary size-3.5" />
                                    <span
                                        >{{
                                            roomType.images.length
                                        }}
                                        photos</span
                                    >
                                </button>
                            </div>

                            <!-- Room Details & Amenities -->
                            <div
                                class="flex flex-col justify-between space-y-4 p-5 md:col-span-5"
                            >
                                <div class="space-y-2">
                                    <div
                                        class="flex flex-wrap items-center gap-2.5"
                                    >
                                        <h3
                                            class="text-foreground text-lg font-bold"
                                        >
                                            {{ roomType.name }}
                                        </h3>
                                        <Badge
                                            variant="secondary"
                                            class="border-emerald-200 bg-emerald-50 font-medium text-emerald-700 dark:border-emerald-800 dark:bg-emerald-950/50 dark:text-emerald-400"
                                        >
                                            {{ roomType.available_count }}
                                            {{ t('common.available') }}
                                        </Badge>
                                    </div>

                                    <p
                                        class="text-muted-foreground line-clamp-2 text-sm leading-relaxed"
                                    >
                                        {{ roomType.description }}
                                    </p>

                                    <Link
                                        v-if="roomType.public_url"
                                        :href="roomType.public_url"
                                        class="text-primary inline-flex items-center gap-1 text-sm font-medium"
                                    >
                                        View details →
                                    </Link>

                                    <div
                                        class="text-muted-foreground flex items-center gap-4 pt-1 text-xs font-medium"
                                    >
                                        <span
                                            class="inline-flex items-center gap-1.5"
                                        >
                                            <BedDouble
                                                class="text-primary/80 size-4"
                                            />
                                            {{
                                                t('common.beds', {
                                                    count: roomType.bed_count,
                                                    type: roomType.bed_type,
                                                })
                                            }}
                                        </span>
                                        <span
                                            class="inline-flex items-center gap-1.5"
                                        >
                                            <Users
                                                class="text-primary/80 size-4"
                                            />
                                            {{
                                                t('common.max_guests', {
                                                    count: roomType.max_occupancy,
                                                })
                                            }}
                                        </span>
                                    </div>
                                </div>

                                <!-- Standardized Lucide Vector Amenities Badges -->
                                <div class="flex flex-wrap gap-1.5 pt-1">
                                    <Badge
                                        v-for="amenity in roomType.amenities"
                                        :key="amenity"
                                        variant="outline"
                                        class="border-border bg-muted/40 text-foreground/80 inline-flex items-center gap-1.5 px-2 py-0.5 text-xs font-normal"
                                    >
                                        <component
                                            :is="getAmenityIcon(amenity)"
                                            class="text-primary/70 size-3.5"
                                            aria-hidden="true"
                                        />
                                        <span>{{
                                            amenity.replace('_', ' ')
                                        }}</span>
                                    </Badge>
                                </div>
                            </div>

                            <!-- Pricing & Multi-Room Quantity Stepper -->
                            <div
                                class="bg-muted/10 border-border flex flex-col items-start justify-between border-t p-5 md:col-span-3 md:items-end md:border-t-0 md:border-l"
                            >
                                <div class="w-full text-left md:text-right">
                                    <div
                                        class="text-foreground text-2xl font-extrabold tracking-tight"
                                    >
                                        {{ formatCurrency(roomType.base_rate) }}
                                    </div>
                                    <div class="text-muted-foreground text-xs">
                                        {{ t('common.per_night') }}
                                    </div>
                                    <div
                                        class="text-foreground mt-2 text-sm font-semibold"
                                    >
                                        {{ t('booking.total_label') }}
                                        {{
                                            formatCurrency(
                                                roomType.total_rate || 0,
                                            )
                                        }}
                                        <span
                                            class="text-muted-foreground text-xs font-normal"
                                            >({{
                                                searchResults?.nights
                                            }}
                                            nights)</span
                                        >
                                    </div>
                                </div>

                                <!-- Quantity Stepper Controls (Accessible & min 44px) -->
                                <div
                                    class="mt-4 flex w-full items-center justify-between gap-3 md:justify-end"
                                >
                                    <span
                                        class="text-muted-foreground text-xs font-medium md:hidden"
                                        >Quantity:</span
                                    >
                                    <div
                                        class="border-border bg-background inline-flex items-center rounded-lg border p-1 shadow-xs"
                                    >
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="icon"
                                            class="hover:bg-muted text-foreground h-9 w-9 rounded-md"
                                            :disabled="
                                                getRoomQuantity(roomType) === 0
                                            "
                                            :aria-label="`Decrease quantity for ${roomType.name}`"
                                            @click="
                                                updateRoomQuantity(roomType, -1)
                                            "
                                        >
                                            <Minus class="size-4" />
                                        </Button>
                                        <span
                                            class="text-foreground w-10 text-center text-sm font-bold tabular-nums select-none"
                                        >
                                            {{ getRoomQuantity(roomType) }}
                                        </span>
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="icon"
                                            class="hover:bg-muted text-foreground h-9 w-9 rounded-md"
                                            :disabled="
                                                getRoomQuantity(roomType) >=
                                                (roomType.available_count ?? 99)
                                            "
                                            :aria-label="`Increase quantity for ${roomType.name}`"
                                            @click="
                                                updateRoomQuantity(roomType, 1)
                                            "
                                        >
                                            <Plus class="size-4" />
                                        </Button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </Card>
                </div>

                <!-- Sticky Bottom Order Dock (Multi-Room Cart Bar) -->
                <div
                    v-if="totalSelectedRooms > 0"
                    class="bg-background/95 border-border fixed inset-x-0 bottom-0 z-40 border-t p-4 shadow-xl backdrop-blur-md transition-all duration-300"
                >
                    <div
                        class="mx-auto flex max-w-5xl flex-col items-center justify-between gap-4 sm:flex-row"
                    >
                        <div class="flex items-center gap-3">
                            <div
                                class="bg-primary/10 text-primary hidden rounded-xl p-2.5 sm:flex"
                            >
                                <Sparkles class="size-5" />
                            </div>
                            <div>
                                <div
                                    class="text-foreground flex items-center gap-2 text-base font-bold"
                                >
                                    <span
                                        >{{ totalSelectedRooms }}
                                        {{
                                            totalSelectedRooms === 1
                                                ? 'Room'
                                                : 'Rooms'
                                        }}
                                        Selected</span
                                    >
                                    <span class="text-muted-foreground">·</span>
                                    <span>{{
                                        formatCurrency(subtotalRoomCharges)
                                    }}</span>
                                </div>
                                <p class="text-muted-foreground text-xs">
                                    {{ searchResults?.nights }} nights stay ·
                                    Taxes and add-ons calculated at checkout
                                </p>
                            </div>
                        </div>

                        <Button
                            size="lg"
                            class="h-12 w-full px-6 text-base font-semibold shadow-md sm:w-auto"
                            @click="step = 3"
                        >
                            <span>Continue to Guest Details</span>
                            <ArrowRight class="ml-2 size-4" />
                        </Button>
                    </div>
                </div>
            </div>

            <!-- Step 3: Guest Information & Multi-Room Occupants -->
            <div v-else-if="step === 3" class="mx-auto max-w-3xl space-y-6">
                <div class="flex items-center justify-between">
                    <Button
                        variant="ghost"
                        size="sm"
                        @click="goBack"
                        class="text-muted-foreground hover:text-foreground h-10 gap-1.5 px-3"
                    >
                        <ArrowLeft class="size-4" /> {{ t('common.back') }}
                    </Button>
                    <h2 class="text-foreground text-xl font-bold">
                        {{ t('booking.guest_title') }}
                    </h2>
                </div>

                <Card class="border-border shadow-sm">
                    <CardHeader>
                        <CardTitle class="text-lg">
                            Primary Contact / Lead Guest
                        </CardTitle>
                        <CardDescription>
                            Reservation confirmation and check-in folio details
                            will be sent here.
                        </CardDescription>
                    </CardHeader>

                    <CardContent class="space-y-5">
                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <div class="space-y-2">
                                <Label for="first_name"
                                    >{{ t('booking.first_name') }} *</Label
                                >
                                <Input
                                    id="first_name"
                                    v-model="guestInfo.first_name"
                                    type="text"
                                    required
                                    placeholder="Jane"
                                    class="h-11 text-base sm:text-sm"
                                />
                            </div>
                            <div class="space-y-2">
                                <Label for="last_name"
                                    >{{ t('booking.last_name') }} *</Label
                                >
                                <Input
                                    id="last_name"
                                    v-model="guestInfo.last_name"
                                    type="text"
                                    required
                                    placeholder="Doe"
                                    class="h-11 text-base sm:text-sm"
                                />
                            </div>
                        </div>

                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <div class="space-y-2">
                                <Label for="email"
                                    >{{ t('booking.email_label') }} *</Label
                                >
                                <Input
                                    id="email"
                                    v-model="guestInfo.email"
                                    type="email"
                                    required
                                    placeholder="jane.doe@example.com"
                                    class="h-11 text-base sm:text-sm"
                                />
                            </div>
                            <div class="space-y-2">
                                <Label for="phone">{{
                                    t('booking.phone_label')
                                }}</Label>
                                <Input
                                    id="phone"
                                    v-model="guestInfo.phone"
                                    type="tel"
                                    placeholder="+234 800 000 0000"
                                    class="h-11 text-base sm:text-sm"
                                />
                            </div>
                        </div>

                        <!-- Multi-Room Occupant Allocations -->
                        <div
                            v-if="roomOccupants.length > 1"
                            class="border-border space-y-4 border-t pt-4"
                        >
                            <div>
                                <h4
                                    class="text-foreground text-sm font-semibold"
                                >
                                    Room Occupant Allocations
                                </h4>
                                <p class="text-muted-foreground text-xs">
                                    Specify the lead guest name for each
                                    assigned room.
                                </p>
                            </div>

                            <div class="grid gap-3">
                                <div
                                    v-for="(occ, idx) in roomOccupants"
                                    :key="occ.roomIndex"
                                    class="border-border bg-muted/20 space-y-2.5 rounded-lg border p-3.5"
                                >
                                    <div
                                        class="flex items-center justify-between"
                                    >
                                        <span
                                            class="text-foreground text-xs font-bold"
                                            >Room {{ occ.roomIndex }}:
                                            {{ occ.roomTypeName }}</span
                                        >
                                        <label
                                            v-if="idx > 0"
                                            class="text-muted-foreground flex cursor-pointer items-center gap-2 text-xs select-none"
                                        >
                                            <input
                                                type="checkbox"
                                                v-model="occ.sameAsLead"
                                                class="border-input text-primary accent-primary size-3.5 rounded"
                                            />
                                            <span>Same as Primary Guest</span>
                                        </label>
                                    </div>
                                    <Input
                                        v-if="!occ.sameAsLead"
                                        v-model="occ.guestName"
                                        :placeholder="`Lead Guest for Room ${occ.roomIndex}`"
                                        class="h-10 text-sm"
                                    />
                                </div>
                            </div>
                        </div>

                        <!-- Special Requests Chips -->
                        <div class="border-border space-y-3 border-t pt-4">
                            <Label>Special Preferences & Requests</Label>
                            <div class="flex flex-wrap gap-2">
                                <button
                                    v-for="tag in commonSpecialRequests"
                                    :key="tag"
                                    type="button"
                                    @click="toggleSpecialRequest(tag)"
                                    class="rounded-lg border px-3 py-1.5 text-xs font-medium transition-colors"
                                    :class="
                                        guestInfo.special_requests.includes(tag)
                                            ? 'bg-primary text-primary-foreground border-primary'
                                            : 'bg-background hover:bg-muted text-muted-foreground border-border'
                                    "
                                >
                                    {{ tag }}
                                </button>
                            </div>
                        </div>
                    </CardContent>

                    <CardFooter class="flex justify-end pt-2">
                        <Button
                            size="lg"
                            :disabled="!canProceedStep3"
                            class="w-full min-w-36 sm:w-auto"
                            @click="step = 4"
                        >
                            {{ t('booking.review') }}
                        </Button>
                    </CardFooter>
                </Card>
            </div>

            <!-- Step 4: Transparent Itemized Summary & Online Payment -->
            <div v-else-if="step === 4" class="mx-auto max-w-3xl space-y-6">
                <div class="flex items-center justify-between">
                    <Button
                        variant="ghost"
                        size="sm"
                        @click="goBack"
                        class="text-muted-foreground hover:text-foreground h-10 gap-1.5 px-3"
                    >
                        <ArrowLeft class="size-4" /> {{ t('common.back') }}
                    </Button>
                    <h2 class="text-foreground text-xl font-bold">
                        {{ t('booking.confirm_title') }}
                    </h2>
                </div>

                <div
                    v-if="submissionError"
                    class="border-destructive/20 bg-destructive/10 text-destructive flex items-center gap-3 rounded-lg border p-4 text-sm"
                    role="alert"
                >
                    <AlertCircle class="size-5 shrink-0" />
                    <span>{{ submissionError }}</span>
                </div>

                <Card class="border-border shadow-sm">
                    <CardHeader>
                        <CardTitle class="text-lg">
                            {{ t('booking.summary_title') }}
                        </CardTitle>
                        <CardDescription>
                            {{ t('booking.summary_description') }}
                        </CardDescription>
                    </CardHeader>

                    <CardContent class="space-y-6">
                        <!-- Itemized Price Receipt -->
                        <div
                            class="border-border bg-card space-y-3 rounded-xl border p-4"
                        >
                            <h4
                                class="text-muted-foreground text-xs font-bold tracking-wider uppercase"
                            >
                                Itemized Stay Breakdown
                            </h4>

                            <div class="divide-border divide-y text-sm">
                                <div class="flex justify-between py-2.5">
                                    <span class="text-muted-foreground"
                                        >Property</span
                                    >
                                    <span
                                        class="text-foreground font-semibold"
                                        >{{ selectedBranchObj?.name }}</span
                                    >
                                </div>
                                <div class="flex justify-between py-2.5">
                                    <span class="text-muted-foreground"
                                        >Dates & Stay Length</span
                                    >
                                    <span class="text-foreground font-semibold"
                                        >{{ checkIn }} → {{ checkOut }} ({{
                                            searchResults?.nights
                                        }}
                                        nights)</span
                                    >
                                </div>
                                <div class="flex justify-between py-2.5">
                                    <span class="text-muted-foreground"
                                        >Lead Guest</span
                                    >
                                    <span class="text-foreground font-semibold"
                                        >{{ guestInfo.first_name }}
                                        {{ guestInfo.last_name }}</span
                                    >
                                </div>

                                <!-- Room list items -->
                                <div
                                    v-for="item in selectedRoomTypesList"
                                    :key="item.roomType.id"
                                    class="flex items-center justify-between py-2.5"
                                >
                                    <span class="text-muted-foreground">
                                        {{ item.roomType.name }} (×
                                        {{ item.quantity }}
                                        {{
                                            item.quantity === 1
                                                ? 'room'
                                                : 'rooms'
                                        }})
                                    </span>
                                    <span class="text-foreground font-semibold">
                                        {{
                                            formatCurrency(
                                                (item.roomType.total_rate ??
                                                    item.roomType.base_rate *
                                                        (searchResults?.nights ??
                                                            1)) * item.quantity,
                                            )
                                        }}
                                    </span>
                                </div>

                                <div
                                    v-if="
                                        selectedHotspotTier &&
                                        selectedHotspotPrice > 0
                                    "
                                    class="flex justify-between py-2.5"
                                >
                                    <span class="text-muted-foreground"
                                        >High-Speed Wi-Fi Upgrade</span
                                    >
                                    <span
                                        class="text-foreground font-semibold"
                                        >{{
                                            formatCurrency(selectedHotspotPrice)
                                        }}</span
                                    >
                                </div>

                                <div
                                    class="flex justify-between py-2.5 text-xs"
                                >
                                    <span class="text-muted-foreground"
                                        >Taxes & Hospitality Levy (7.5%
                                        VAT)</span
                                    >
                                    <span class="text-foreground font-medium">{{
                                        formatCurrency(taxEstimated)
                                    }}</span>
                                </div>

                                <div
                                    class="text-foreground flex items-center justify-between pt-4 text-base font-extrabold"
                                >
                                    <span>Total Due Online</span>
                                    <span
                                        class="text-primary text-2xl font-black"
                                        >{{ formatCurrency(grandTotal) }}</span
                                    >
                                </div>
                            </div>
                        </div>

                        <!-- Wi-Fi Add-On Radio Cards -->
                        <div
                            v-if="searchResults?.hotspot_tiers?.length"
                            class="space-y-3"
                        >
                            <Label class="text-sm font-semibold"
                                >Wi-Fi Internet Upgrades</Label
                            >
                            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                <label
                                    v-for="tier in searchResults.hotspot_tiers"
                                    :key="tier.id"
                                    class="border-border relative flex cursor-pointer rounded-xl border p-3.5 shadow-xs transition-all"
                                    :class="
                                        selectedHotspotTier === tier.id
                                            ? 'ring-primary border-primary bg-primary/5 ring-2'
                                            : 'hover:border-border/80 bg-card'
                                    "
                                >
                                    <input
                                        v-model="selectedHotspotTier"
                                        type="radio"
                                        name="hotspot_tier"
                                        :value="tier.id"
                                        class="sr-only"
                                    />
                                    <div
                                        class="flex w-full items-center justify-between"
                                    >
                                        <div class="space-y-0.5">
                                            <div
                                                class="text-foreground text-sm font-bold"
                                            >
                                                {{ tier.name }}
                                            </div>
                                            <div
                                                class="text-muted-foreground text-xs"
                                            >
                                                Up to
                                                {{ tier.device_limit }} devices
                                            </div>
                                        </div>
                                        <div
                                            class="text-foreground text-sm font-bold"
                                        >
                                            {{
                                                tier.price_minor === 0
                                                    ? 'Included Free'
                                                    : formatCurrency(
                                                          tier.price_minor,
                                                      )
                                            }}
                                        </div>
                                    </div>
                                </label>
                            </div>
                        </div>

                        <!-- Payment Gateway Selector (Paystack & Flutterwave) -->
                        <div class="space-y-3 pt-2">
                            <div class="flex items-center justify-between">
                                <Label class="text-sm font-semibold"
                                    >Select Secure Payment Gateway</Label
                                >
                                <span
                                    class="inline-flex items-center gap-1 text-[11px] font-medium text-emerald-600 dark:text-emerald-400"
                                >
                                    <ShieldCheck class="size-3.5" /> 256-bit SSL
                                    Encrypted
                                </span>
                            </div>

                            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                <!-- Paystack -->
                                <label
                                    class="relative flex cursor-pointer rounded-xl border p-4 shadow-xs transition-all"
                                    :class="
                                        selectedPaymentGateway === 'paystack'
                                            ? 'ring-primary border-primary bg-primary/5 ring-2'
                                            : 'border-border hover:border-border/80 bg-card'
                                    "
                                >
                                    <input
                                        v-model="selectedPaymentGateway"
                                        type="radio"
                                        name="payment_gateway"
                                        value="paystack"
                                        class="sr-only"
                                    />
                                    <div class="flex items-center gap-3">
                                        <div
                                            class="flex size-10 items-center justify-center rounded-lg bg-emerald-500/10 text-base font-bold text-emerald-600"
                                        >
                                            P
                                        </div>
                                        <div>
                                            <div
                                                class="text-foreground text-sm font-bold"
                                            >
                                                Paystack
                                            </div>
                                            <div
                                                class="text-muted-foreground text-xs"
                                            >
                                                Cards, Bank Transfer, Apple Pay,
                                                USSD
                                            </div>
                                        </div>
                                    </div>
                                </label>

                                <!-- Flutterwave -->
                                <label
                                    class="relative flex cursor-pointer rounded-xl border p-4 shadow-xs transition-all"
                                    :class="
                                        selectedPaymentGateway === 'flutterwave'
                                            ? 'ring-primary border-primary bg-primary/5 ring-2'
                                            : 'border-border hover:border-border/80 bg-card'
                                    "
                                >
                                    <input
                                        v-model="selectedPaymentGateway"
                                        type="radio"
                                        name="payment_gateway"
                                        value="flutterwave"
                                        class="sr-only"
                                    />
                                    <div class="flex items-center gap-3">
                                        <div
                                            class="flex size-10 items-center justify-center rounded-lg bg-orange-500/10 text-base font-bold text-orange-600"
                                        >
                                            F
                                        </div>
                                        <div>
                                            <div
                                                class="text-foreground text-sm font-bold"
                                            >
                                                Flutterwave
                                            </div>
                                            <div
                                                class="text-muted-foreground text-xs"
                                            >
                                                Debit Cards, Barter, Mobile
                                                Money
                                            </div>
                                        </div>
                                    </div>
                                </label>
                            </div>
                        </div>

                        <!-- Terms & Conditions Checkbox -->
                        <div class="flex items-start space-x-3 pt-3">
                            <input
                                id="terms"
                                v-model="termsAgreed"
                                type="checkbox"
                                name="terms"
                                class="border-input text-primary accent-primary mt-0.5 size-4 shrink-0 cursor-pointer rounded"
                            />
                            <Label
                                for="terms"
                                class="text-muted-foreground cursor-pointer text-xs leading-normal select-none"
                            >
                                {{ t('booking.terms') }}
                            </Label>
                        </div>
                    </CardContent>

                    <CardFooter class="flex justify-end pt-2">
                        <Button
                            size="lg"
                            data-testid="booking-pay"
                            :disabled="isSubmitting || !termsAgreed"
                            class="h-12 w-full min-w-56 text-base font-bold shadow-md sm:w-auto"
                            @click="submitBooking"
                        >
                            <Loader2
                                v-if="isSubmitting"
                                class="mr-2 h-5 w-5 animate-spin"
                            />
                            <span>
                                {{
                                    isSubmitting
                                        ? 'Connecting to Gateway...'
                                        : `Pay ${formatCurrency(grandTotal)} via ${selectedPaymentGateway === 'paystack' ? 'Paystack' : 'Flutterwave'}`
                                }}
                            </span>
                        </Button>
                    </CardFooter>
                </Card>
            </div>
        </main>

        <!-- Room Image Gallery Dialog Modal -->
        <Dialog
            :open="previewGallery !== null"
            @update:open="
                (val: boolean) => (!val ? (previewGallery = null) : null)
            "
        >
            <DialogContent class="sm:max-w-2xl">
                <DialogHeader>
                    <DialogTitle>{{ previewGallery?.roomName }}</DialogTitle>
                    <DialogDescription
                        >Photography and interior gallery</DialogDescription
                    >
                </DialogHeader>

                <div
                    v-if="previewGallery && previewGallery.images.length > 0"
                    class="grid gap-3 pt-2"
                >
                    <img
                        :src="previewGallery.images[0]"
                        :alt="previewGallery.roomName"
                        class="h-72 w-full rounded-xl object-cover"
                    />
                    <div
                        v-if="previewGallery.images.length > 1"
                        class="grid grid-cols-3 gap-2"
                    >
                        <img
                            v-for="(img, idx) in previewGallery.images.slice(1)"
                            :key="idx"
                            :src="img"
                            :alt="`${previewGallery.roomName} view ${idx + 2}`"
                            class="h-24 w-full rounded-lg object-cover"
                        />
                    </div>
                </div>
            </DialogContent>
        </Dialog>
    </div>
</template>
