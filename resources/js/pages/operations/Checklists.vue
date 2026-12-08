<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { ref } from 'vue';

interface ChecklistItem {
    id: number;
    task: string;
    done: boolean;
    checked_at: string | null;
    note: string | null;
}

interface OperationalChecklist {
    id: number;
    department: string;
    shift_type: string;
    title: string;
    items: ChecklistItem[];
    status: string;
    completed_by_user?: { name: string } | null;
    verified_by_user?: { name: string } | null;
    created_at: string;
}

const props = defineProps<{
    branch: { id: number; name: string; code: string };
    checklists: {
        data: OperationalChecklist[];
        current_page: number;
        last_page: number;
        total: number;
    };
    filters: { department?: string; shift_type?: string; status?: string };
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: '/dashboard' },
            { title: 'Operations', href: '#' },
            { title: 'Checklists', href: '#' },
        ],
    },
});

const showCreateModal = ref(false);
const newChecklistForm = useForm({
    department: 'front_desk',
    shift_type: 'morning',
    title: '',
    tasks: [
        'Check cash float & keys',
        'Review VIP arrivals',
        'Verify system backups',
    ],
});

const addTask = () => {
    newChecklistForm.tasks.push('');
};

const removeTask = (index: number) => {
    newChecklistForm.tasks.splice(index, 1);
};

const submitCreate = () => {
    newChecklistForm.post(
        `/branches/${props.branch.id}/operations/checklists`,
        {
            onSuccess: () => {
                showCreateModal.value = false;
                newChecklistForm.reset();
            },
        },
    );
};

const checkItemForm = useForm();
const completeChecklistForm = useForm();
const verifyChecklistForm = useForm();

const checkItem = (checklistId: number, itemId: number) => {
    checkItemForm.post(
        `/branches/${props.branch.id}/operations/checklists/${checklistId}/items/${itemId}/check`,
        { preserveScroll: true },
    );
};

const completeChecklist = (checklistId: number) => {
    completeChecklistForm.post(
        `/branches/${props.branch.id}/operations/checklists/${checklistId}/complete`,
        { preserveScroll: true },
    );
};

const verifyChecklist = (checklistId: number) => {
    verifyChecklistForm.post(
        `/branches/${props.branch.id}/operations/checklists/${checklistId}/verify`,
        { preserveScroll: true },
    );
};
</script>

<template>
    <div class="p-6">
        <Head title="Operational Checklists" />

        <div class="mb-6 flex items-center justify-between">
            <div>
                <h1 class="text-foreground text-2xl font-bold">
                    Operational Checklists & Handover
                </h1>
                <p class="text-muted-foreground text-sm">
                    {{ branch.name }} ({{ branch.code }})
                </p>
            </div>
            <Button @click="showCreateModal = true">Create Checklist</Button>
        </div>

        <div class="space-y-6">
            <div
                v-for="cl in checklists.data"
                :key="cl.id"
                class="border-border bg-card rounded-lg border p-5 shadow-sm"
            >
                <div
                    class="border-border flex items-start justify-between border-b pb-3"
                >
                    <div>
                        <div class="flex items-center gap-2">
                            <h3 class="text-foreground text-lg font-semibold">
                                {{ cl.title }}
                            </h3>
                            <Badge variant="outline" class="capitalize">
                                {{ cl.department.replace('_', ' ') }} &bull;
                                {{ cl.shift_type }}
                            </Badge>
                        </div>
                        <p class="text-muted-foreground text-xs">
                            Created:
                            {{ new Date(cl.created_at).toLocaleString() }}
                        </p>
                    </div>
                    <Badge
                        :variant="
                            cl.status === 'reviewed'
                                ? 'default'
                                : cl.status === 'completed'
                                  ? 'secondary'
                                  : 'outline'
                        "
                        class="capitalize"
                    >
                        {{ cl.status }}
                    </Badge>
                </div>

                <!-- Checklist Items -->
                <div class="mt-4 space-y-2">
                    <div
                        v-for="item in cl.items"
                        :key="item.id"
                        class="border-border/50 hover:bg-muted/30 flex items-center justify-between rounded-md border p-2.5"
                    >
                        <div class="flex items-center gap-3">
                            <input
                                type="checkbox"
                                :checked="item.done"
                                :disabled="cl.status !== 'pending' || item.done"
                                class="border-input h-4 w-4 rounded"
                                @change="checkItem(cl.id, item.id)"
                            />
                            <span
                                :class="{
                                    'text-muted-foreground line-through':
                                        item.done,
                                    'text-foreground font-medium': !item.done,
                                }"
                            >
                                {{ item.task }}
                            </span>
                        </div>
                        <span
                            v-if="item.checked_at"
                            class="text-muted-foreground text-xs"
                        >
                            Done at
                            {{ new Date(item.checked_at).toLocaleTimeString() }}
                        </span>
                    </div>
                </div>

                <!-- Footer / Signoff -->
                <div
                    class="border-border text-muted-foreground mt-4 flex items-center justify-between border-t pt-3 text-xs"
                >
                    <div>
                        <span v-if="cl.completed_by_user"
                            >Completed by {{ cl.completed_by_user.name }} &bull;
                        </span>
                        <span v-if="cl.verified_by_user"
                            >Verified by {{ cl.verified_by_user.name }}</span
                        >
                    </div>
                    <div class="flex gap-2">
                        <Button
                            v-if="cl.status === 'pending'"
                            size="sm"
                            :disabled="completeChecklistForm.processing"
                            @click="completeChecklist(cl.id)"
                        >
                            Complete Checklist
                        </Button>
                        <Button
                            v-if="cl.status === 'completed'"
                            size="sm"
                            variant="outline"
                            :disabled="verifyChecklistForm.processing"
                            @click="verifyChecklist(cl.id)"
                        >
                            Supervisor Verification
                        </Button>
                    </div>
                </div>
            </div>

            <div
                v-if="checklists.data.length === 0"
                class="border-border text-muted-foreground rounded-lg border border-dashed p-12 text-center"
            >
                No active operational checklists for this filter.
            </div>
        </div>

        <!-- Create Modal -->
        <div
            v-if="showCreateModal"
            class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4"
        >
            <div
                class="border-border bg-background w-full max-w-lg rounded-lg border p-6 shadow-xl"
            >
                <h3 class="text-lg font-semibold">
                    Create Operational Checklist
                </h3>
                <form @submit.prevent="submitCreate" class="mt-4 space-y-4">
                    <div>
                        <label class="text-sm font-medium">Title</label>
                        <input
                            v-model="newChecklistForm.title"
                            type="text"
                            required
                            class="border-input bg-background mt-1 w-full rounded-md border px-3 py-2 text-sm"
                            placeholder="e.g. Front Desk Shift Handover"
                        />
                    </div>

                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <label class="text-sm font-medium"
                                >Department</label
                            >
                            <select
                                v-model="newChecklistForm.department"
                                class="border-input bg-background mt-1 w-full rounded-md border px-3 py-2 text-sm"
                            >
                                <option value="front_desk">Front Desk</option>
                                <option value="housekeeping">
                                    Housekeeping
                                </option>
                                <option value="food_beverage">
                                    Food & Beverage
                                </option>
                                <option value="security">Security</option>
                                <option value="maintenance">Maintenance</option>
                            </select>
                        </div>
                        <div>
                            <label class="text-sm font-medium"
                                >Shift Type</label
                            >
                            <select
                                v-model="newChecklistForm.shift_type"
                                class="border-input bg-background mt-1 w-full rounded-md border px-3 py-2 text-sm"
                            >
                                <option value="morning">Morning Shift</option>
                                <option value="evening">Evening Shift</option>
                                <option value="night">Night Shift</option>
                            </select>
                        </div>
                    </div>

                    <div>
                        <div class="flex items-center justify-between">
                            <label class="text-sm font-medium">Tasks</label>
                            <button
                                type="button"
                                class="text-primary text-xs underline"
                                @click="addTask"
                            >
                                + Add Task
                            </button>
                        </div>
                        <div class="mt-2 space-y-2">
                            <div
                                v-for="(task, idx) in newChecklistForm.tasks"
                                :key="idx"
                                class="flex gap-2"
                            >
                                <input
                                    v-model="newChecklistForm.tasks[idx]"
                                    type="text"
                                    required
                                    class="border-input bg-background w-full rounded-md border px-3 py-1.5 text-sm"
                                />
                                <button
                                    v-if="newChecklistForm.tasks.length > 1"
                                    type="button"
                                    class="text-destructive text-xs"
                                    @click="removeTask(idx)"
                                >
                                    &times;
                                </button>
                            </div>
                        </div>
                    </div>

                    <div class="flex justify-end gap-2 pt-2">
                        <Button
                            type="button"
                            variant="outline"
                            @click="showCreateModal = false"
                            >Cancel</Button
                        >
                        <Button
                            type="submit"
                            :disabled="newChecklistForm.processing"
                            >Create Checklist</Button
                        >
                    </div>
                </form>
            </div>
        </div>
    </div>
</template>
