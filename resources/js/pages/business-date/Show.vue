<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { Button } from '@/components/ui/button';
import { useIdempotentForm } from '@/lib/idempotency';

interface BusinessDate {
    id: number;
    business_date: string;
    status: string;
    opened_at: string | null;
    closed_at: string | null;
    close_summary: Record<string, unknown> | null;
}

const props = defineProps<{
    branch: { id: number; name: string; code: string; timezone: string };
    current: BusinessDate;
    history: BusinessDate[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: '/dashboard' },
            { title: 'Business Date', href: '#' },
        ],
    },
});

const { form: advanceForm, withKey } = useIdempotentForm({});

function advance() {
    advanceForm.post(
        `/branches/${props.branch.id}/business-date/advance`,
        withKey,
    );
}
</script>

<template>
    <Head title="Business Date" />
    <div class="space-y-6 p-6">
        <div class="flex items-center justify-between">
            <div>
                <h1 class="text-2xl font-semibold">
                    Business Date — {{ branch.name }}
                </h1>
                <p class="text-muted-foreground text-sm">
                    Timezone: {{ branch.timezone }} · All postings anchor to
                    this date.
                </p>
            </div>
            <div class="flex items-center gap-3">
                <span
                    class="rounded-full bg-emerald-100 px-3 py-1 text-sm font-medium text-emerald-800"
                >
                    {{ current.business_date }} · {{ current.status }}
                </span>
                <Button @click="advance" :disabled="advanceForm.processing">
                    Advance to next day
                </Button>
            </div>
        </div>

        <div class="rounded-lg border">
            <table class="w-full text-sm">
                <thead>
                    <tr class="text-muted-foreground border-b text-left">
                        <th class="p-3">Date</th>
                        <th class="p-3">Status</th>
                        <th class="p-3">Opened</th>
                        <th class="p-3">Closed</th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="row in history"
                        :key="row.id"
                        class="border-b last:border-0"
                    >
                        <td class="p-3 font-medium">{{ row.business_date }}</td>
                        <td class="p-3">{{ row.status }}</td>
                        <td class="p-3">{{ row.opened_at ?? '—' }}</td>
                        <td class="p-3">{{ row.closed_at ?? '—' }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</template>
