<script setup lang="ts">
import SeoHead from '@/components/marketing/SeoHead.vue';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import LocaleSwitcher from '@/components/LocaleSwitcher.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { formatCurrencyWithCode } from '@/lib/format';
import type { MarketingSeo } from '@/types/marketing';

interface Branch {
    id: number;
    name: string;
    slug: string;
    city?: string | null;
    currency_code: string;
    currency_symbol: string;
    locale?: string;
}

interface RoomType {
    id: number;
    name: string;
    code: string;
    slug?: string | null;
    description?: string | null;
    base_rate: number;
    max_occupancy: number;
    max_adults?: number | null;
    max_children?: number | null;
    max_infants?: number | null;
    bed_count: number;
    bed_type: string;
    size_sqm?: number | null;
    view_type?: string | null;
    amenities?: string[];
    images?: string[];
    image_urls?: string[];
    is_active: boolean;
    is_public: boolean;
}

const props = defineProps<{
    branch: Branch;
    roomType: RoomType;
    available: boolean;
    available_count: number;
    effective_rate: number;
    seo: MarketingSeo;
}>();
</script>

<template>
    <div class="bg-background min-h-screen pb-24">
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
                            {{ props.branch.name }}
                        </h1>
                        <p class="text-muted-foreground mt-1 text-xs">
                            {{ props.branch.city ?? 'Hotel' }}
                        </p>
                    </div>
                </div>
                <LocaleSwitcher />
            </div>
        </header>

        <main class="mx-auto max-w-6xl px-4 py-6 sm:py-8">
            <!-- Room type summary -->
            <div class="grid gap-5 md:grid-cols-3">
                <!-- Visual -->
                <Card class="overflow-hidden">
                    <CardHeader>
                        <CardTitle>{{ props.roomType.name }}</CardTitle>
                        <CardDescription>
                            {{ props.roomType.code }}
                            <span
                                v-if="!props.available"
                                class="ml-2 text-xs font-medium text-amber-600 dark:text-amber-400"
                            >
                                Sold out tonight
                            </span>
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <div
                            v-if="
                                props.roomType.image_urls &&
                                props.roomType.image_urls.length > 0
                            "
                        >
                            <img
                                :src="props.roomType.image_urls[0]"
                                :alt="props.roomType.name"
                                class="h-56 w-full rounded-lg object-cover"
                            />
                        </div>
                        <div
                            v-else
                            class="bg-muted/50 text-muted-foreground flex h-56 items-center justify-center rounded-lg border border-dashed"
                        >
                            <span class="text-sm">No photos for this type</span>
                        </div>
                    </CardContent>
                </Card>

                <!-- Details -->
                <Card>
                    <CardHeader>
                        <CardTitle>Details</CardTitle>
                    </CardHeader>
                    <CardContent
                        class="text-muted-foreground space-y-2 text-sm"
                    >
                        <div class="flex justify-between gap-2">
                            <dt>Nightly rate</dt>
                            <dd class="text-foreground font-semibold">
                                {{
                                    formatCurrencyWithCode(
                                        props.effective_rate,
                                        props.branch.currency_code,
                                    )
                                }}
                            </dd>
                        </div>
                        <div class="flex justify-between gap-2">
                            <dt>Available tonight</dt>
                            <dd class="text-foreground font-semibold">
                                {{ props.available_count }}
                            </dd>
                        </div>
                        <div class="flex justify-between gap-2">
                            <dt>Adults</dt>
                            <dd>
                                {{
                                    props.roomType.max_adults ??
                                    props.roomType.max_occupancy
                                }}
                            </dd>
                        </div>
                        <div class="flex justify-between gap-2">
                            <dt>Children</dt>
                            <dd>{{ props.roomType.max_children ?? 0 }}</dd>
                        </div>
                        <div class="flex justify-between gap-2">
                            <dt>Infants</dt>
                            <dd>{{ props.roomType.max_infants ?? 0 }}</dd>
                        </div>
                        <div class="flex justify-between gap-2">
                            <dt>Beds</dt>
                            <dd>
                                {{ props.roomType.bed_count }}
                                {{ props.roomType.bed_type }}
                            </dd>
                        </div>
                        <div
                            v-if="props.roomType.size_sqm"
                            class="flex justify-between gap-2"
                        >
                            <dt>Size</dt>
                            <dd>{{ props.roomType.size_sqm }} m²</dd>
                        </div>
                        <div
                            v-if="props.roomType.view_type"
                            class="flex justify-between gap-2"
                        >
                            <dt>View</dt>
                            <dd>
                                {{
                                    props.roomType.view_type.replace(/_/g, ' ')
                                }}
                            </dd>
                        </div>
                    </CardContent>
                </Card>

                <!-- Amenities + CTA -->
                <Card>
                    <CardHeader>
                        <CardTitle>Amenities</CardTitle>
                    </CardHeader>
                    <CardContent class="space-y-4">
                        <div
                            v-if="
                                props.roomType.amenities &&
                                props.roomType.amenities.length
                            "
                        >
                            <div class="flex flex-wrap gap-1">
                                <Badge
                                    v-for="amenity in props.roomType.amenities"
                                    :key="amenity"
                                    variant="outline"
                                >
                                    {{ amenity.replace(/_/g, ' ') }}
                                </Badge>
                            </div>
                        </div>
                        <p v-else class="text-muted-foreground text-sm">
                            No amenities configured.
                        </p>
                        <p class="text-muted-foreground text-sm">
                            {{
                                props.roomType.description ||
                                'A room at ' + props.branch.name + '.'
                            }}
                        </p>
                        <Button as-child>
                            <Link
                                :href="`/book?branch_id=${props.branch.id}&room_type_id=${props.roomType.id}`"
                            >
                                Book this room type
                            </Link>
                        </Button>
                    </CardContent>
                </Card>
            </div>
        </main>

        <SeoHead :seo="props.seo" />
    </div>
</template>
