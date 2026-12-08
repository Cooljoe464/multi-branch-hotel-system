<script setup lang="ts">
import { ref, computed } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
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

interface Branch {
    id: number;
    name: string;
    code: string;
}
interface Candidate {
    id: number;
    first_name: string;
    last_name: string;
    email: string | null;
    total_stays: number;
    dedup_hash: string | null;
}

const props = defineProps<{
    branch: Branch;
    candidates: Candidate[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: '/dashboard' },
            { title: 'Merge Duplicates', href: '/guests' },
        ],
    },
});

const groups = computed(() => {
    const map = new Map<string, Candidate[]>();
    for (const c of props.candidates) {
        const key = c.dedup_hash ?? `single-${c.id}`;
        if (!map.has(key)) map.set(key, []);
        map.get(key)!.push(c);
    }
    return [...map.entries()].filter(([, rows]) => rows.length > 1);
});

const showModal = ref(false);
const mergeForm = useForm({
    surviving_guest_id: '' as string,
    retired_guest_id: '' as string,
});

mergeForm.transform((data) => ({
    ...data,
    surviving_guest_id: parseInt(data.surviving_guest_id),
    retired_guest_id: parseInt(data.retired_guest_id),
}));

const openMerge = (survivor: number, retired: number) => {
    mergeForm.surviving_guest_id = String(survivor);
    mergeForm.retired_guest_id = String(retired);
    showModal.value = true;
};

const submit = () => {
    mergeForm.post('/guests/merges', {
        onSuccess: () => {
            showModal.value = false;
        },
    });
};
</script>

<template>
    <Head title="Merge Duplicates" />
    <div class="p-6">
        <div class="mb-6 flex items-center justify-between">
            <div>
                <h1 class="text-foreground text-2xl font-bold">
                    Duplicate Candidates
                </h1>
                <p class="text-muted-foreground text-sm">
                    Grouped by match hash. Merging retires one profile into the
                    survivor.
                </p>
            </div>
            <Button variant="outline" @click="showModal = true"
                >Manual Merge</Button
            >
        </div>

        <div
            v-if="groups.length === 0"
            class="border-border text-muted-foreground rounded-lg border p-8 text-center text-sm"
        >
            No duplicate groups right now.
        </div>

        <div
            v-for="[hash, rows] in groups"
            :key="hash"
            class="border-border mb-6 rounded-lg border"
        >
            <table class="w-full caption-bottom text-sm">
                <thead class="bg-muted/50">
                    <tr>
                        <th
                            class="text-muted-foreground h-12 px-4 text-left font-medium"
                        >
                            Guest
                        </th>
                        <th
                            class="text-muted-foreground h-12 px-4 text-left font-medium"
                        >
                            Email
                        </th>
                        <th
                            class="text-muted-foreground h-12 px-4 text-left font-medium"
                        >
                            Stays
                        </th>
                        <th
                            class="text-muted-foreground h-12 px-4 text-right font-medium"
                        >
                            Merge Into
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="c in rows"
                        :key="c.id"
                        class="border-border hover:bg-muted/50 border-t"
                    >
                        <td class="text-foreground p-4">
                            {{ c.first_name }} {{ c.last_name }}
                            <span class="text-muted-foreground text-xs"
                                >#{{ c.id }}</span
                            >
                        </td>
                        <td class="text-muted-foreground p-4">
                            {{ c.email ?? '—' }}
                        </td>
                        <td class="text-muted-foreground p-4">
                            {{ c.total_stays }}
                        </td>
                        <td class="p-4">
                            <div class="flex justify-end gap-2">
                                <Button
                                    v-for="other in rows.filter(
                                        (r) => r.id !== c.id,
                                    )"
                                    :key="other.id"
                                    size="sm"
                                    variant="outline"
                                    @click="openMerge(other.id, c.id)"
                                >
                                    Into #{{ other.id }}
                                </Button>
                            </div>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <Dialog :open="showModal" @update:open="showModal = $event">
            <DialogContent class="max-w-lg">
                <DialogHeader
                    ><DialogTitle>Merge Profiles</DialogTitle></DialogHeader
                >
                <form @submit.prevent="submit" class="space-y-4">
                    <div class="grid gap-2">
                        <Label>Surviving guest ID</Label
                        ><Input
                            v-model="mergeForm.surviving_guest_id"
                            inputmode="numeric"
                            required
                        />
                    </div>
                    <div class="grid gap-2">
                        <Label>Retired guest ID</Label
                        ><Input
                            v-model="mergeForm.retired_guest_id"
                            inputmode="numeric"
                            required
                        />
                    </div>
                    <DialogFooter
                        ><Button type="submit">Merge</Button></DialogFooter
                    >
                </form>
            </DialogContent>
        </Dialog>
    </div>
</template>
