<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { ref } from 'vue';

interface SpaAppointment {
    id: number;
    guest_name: string;
    scheduled_at: string;
    duration_minutes: number;
    status: string;
    service: { name: string };
    treatment_room?: { name: string } | null;
}

interface SpaTherapistWithAppointments {
    id: number;
    name: string;
    specialties: string[] | null;
    appointments: SpaAppointment[];
}

const props = defineProps<{
    branch: { id: number; name: string; code: string };
    date: string;
    therapists: SpaTherapistWithAppointments[];
    rooms: any[];
    services: any[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: '/dashboard' },
            { title: 'Spa & Wellness', href: '#' },
            { title: 'Schedule', href: '#' },
        ],
    },
});

const selectedDate = ref(props.date);

const changeDate = (newDate: string) => {
    selectedDate.value = newDate;
    router.get(
        `/branches/${props.branch.id}/spa/schedule`,
        { date: newDate },
        { preserveState: true },
    );
};
</script>

<template>
    <div class="p-6">
        <Head title="Spa Therapist Schedule" />

        <div class="mb-6 flex items-center justify-between">
            <div>
                <h1 class="text-foreground text-2xl font-bold">
                    Therapist Schedule & Allocation
                </h1>
                <p class="text-muted-foreground text-sm">
                    {{ branch.name }} ({{ branch.code }})
                </p>
            </div>
            <div class="flex items-center gap-3">
                <input
                    type="date"
                    :value="selectedDate"
                    class="border-input bg-background rounded-md border px-3 py-2 text-sm"
                    @change="
                        (e: Event) =>
                            changeDate((e.target as HTMLInputElement).value)
                    "
                />
                <Button as-child variant="outline">
                    <Link :href="`/branches/${branch.id}/spa/appointments`">
                        List View
                    </Link>
                </Button>
            </div>
        </div>

        <!-- Schedule Grid by Therapist -->
        <div class="grid grid-cols-1 gap-6 md:grid-cols-2 lg:grid-cols-3">
            <div
                v-for="therapist in therapists"
                :key="therapist.id"
                class="border-border bg-card rounded-lg border p-5 shadow-sm"
            >
                <div class="border-border border-b pb-3">
                    <h3 class="text-foreground text-lg font-semibold">
                        {{ therapist.name }}
                    </h3>
                    <p class="text-muted-foreground text-xs">
                        {{
                            therapist.specialties?.join(', ') ||
                            'General Therapist'
                        }}
                    </p>
                </div>

                <div class="mt-4 space-y-3">
                    <div
                        v-for="app in therapist.appointments"
                        :key="app.id"
                        class="border-border/80 bg-muted/40 rounded border p-3 text-sm"
                    >
                        <div class="flex items-center justify-between">
                            <span class="text-foreground font-medium">
                                {{
                                    new Date(
                                        app.scheduled_at,
                                    ).toLocaleTimeString([], {
                                        hour: '2-digit',
                                        minute: '2-digit',
                                    })
                                }}
                                ({{ app.duration_minutes }}m)
                            </span>
                            <Badge variant="outline" class="text-xs capitalize">
                                {{ app.status }}
                            </Badge>
                        </div>
                        <div class="text-foreground mt-1 font-semibold">
                            {{ app.guest_name }}
                        </div>
                        <div class="text-muted-foreground text-xs">
                            {{ app.service.name }} &bull;
                            {{ app.treatment_room?.name || 'Any Room' }}
                        </div>
                    </div>

                    <div
                        v-if="therapist.appointments.length === 0"
                        class="text-muted-foreground py-6 text-center text-sm"
                    >
                        No appointments scheduled for this date.
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>
