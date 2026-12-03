<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Card, CardHeader, CardTitle, CardContent } from '@/components/ui/card';
import { Badge } from '@/components/ui/badge';
import { Checkbox } from '@/components/ui/checkbox';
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
import { Plus, Pencil, Trash2, Loader2, Users, Search } from '@lucide/vue';

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: '/dashboard' },
            { title: 'Administration', href: '/admin/users' },
            { title: 'Users', href: '/admin/users' },
        ],
    },
});

type RoleAssignment = {
    role: string;
    scope_type: string;
    tenant_id: number | null;
    branch_id: number | null;
};

interface User {
    id: number;
    name: string;
    email: string;
    is_global_admin: boolean;
    roles: string[];
    role_assignments?: RoleAssignment[];
    current_branch: { id: number; name: string } | null;
    branch_ids: number[];
    default_branch_id: number | null;
    last_login_at: string | null;
}

const props = defineProps<{
    users: User[];
    roles: Record<number, string>;
    roleScopes?: Record<string, string>;
    branches: Array<{ id: number; name: string }>;
    canGrantPlatformAdmin: boolean;
}>();

const search = ref('');
const deleteUserForm = useForm();
const dialogOpen = ref(false);
const editingUser = ref<User | null>(null);
const deletingId = ref<number | null>(null);

const userForm = useForm({
    name: '',
    email: '',
    password: '',
    password_confirmation: '',
    is_global_admin: false,
    selectedRoles: [] as string[],
    branchIds: [] as number[],
    defaultBranchId: null as number | null,
    branchRoles: {} as Record<number, string>,
});

userForm.transform((data) => {
    const branchIds = data.branchIds.map(Number);
    const defaultBranchId =
        data.defaultBranchId !== null && data.defaultBranchId !== undefined
            ? Number(data.defaultBranchId)
            : (branchIds[0] ?? null);
    const roles = Array.from(
        new Set([
            ...data.selectedRoles,
            ...Object.values(data.branchRoles).filter(Boolean),
        ]),
    );

    return {
        name: data.name,
        email: data.email,
        password: data.password || undefined,
        password_confirmation:
            data.password_confirmation || data.password || undefined,
        is_global_admin: data.is_global_admin,
        roles,
        branch_ids: branchIds,
        default_branch_id: defaultBranchId,
        role_assignments: buildRoleAssignments(data),
    };
});

const filteredUsers = computed(() => {
    if (!search.value) return props.users;
    const q = search.value.toLowerCase();
    return props.users.filter(
        (u) =>
            u.name.toLowerCase().includes(q) ||
            u.email.toLowerCase().includes(q),
    );
});

function openCreate() {
    userForm.clearErrors();
    editingUser.value = null;
    userForm.name = '';
    userForm.email = '';
    userForm.password = '';
    userForm.password_confirmation = '';
    userForm.is_global_admin = false;
    userForm.selectedRoles = [];
    userForm.branchIds = [];
    userForm.defaultBranchId = null;
    userForm.branchRoles = {};
    dialogOpen.value = true;
}

function openEdit(user: User) {
    userForm.clearErrors();
    editingUser.value = user;
    const branchRoles: Record<number, string> = {};
    for (const assignment of user.role_assignments ?? []) {
        if (assignment.scope_type === 'branch' && assignment.branch_id) {
            branchRoles[assignment.branch_id] = assignment.role;
        }
    }
    userForm.name = user.name;
    userForm.email = user.email;
    userForm.password = '';
    userForm.password_confirmation = '';
    userForm.is_global_admin = user.is_global_admin;
    userForm.selectedRoles = [...user.roles];
    userForm.branchIds = [...user.branch_ids];
    userForm.defaultBranchId = user.default_branch_id;
    userForm.branchRoles = branchRoles;
    dialogOpen.value = true;
}

function toggleRole(roleName: string, checked: boolean) {
    const idx = userForm.selectedRoles.indexOf(roleName);
    if (checked && idx < 0) {
        userForm.selectedRoles.push(roleName);
    } else if (!checked && idx >= 0) {
        userForm.selectedRoles.splice(idx, 1);
    }
}

function toggleBranch(branchId: number, checked: boolean) {
    const idx = userForm.branchIds.indexOf(branchId);
    if (!checked && idx >= 0) {
        userForm.branchIds.splice(idx, 1);
        if (userForm.defaultBranchId === branchId) {
            userForm.defaultBranchId = userForm.branchIds[0] ?? null;
        }
    } else if (checked && idx < 0) {
        userForm.branchIds.push(branchId);
        if (!userForm.defaultBranchId) {
            userForm.defaultBranchId = branchId;
        }
    }
}

function buildRoleAssignments(data: {
    selectedRoles: string[];
    branchIds: number[];
    branchRoles: Record<number, string>;
}): RoleAssignment[] {
    const assignments: RoleAssignment[] = [];
    const scopes = props.roleScopes ?? {};

    for (const role of data.selectedRoles) {
        const scope = scopes[role] ?? 'branch';
        if (scope !== 'branch') {
            assignments.push({
                role,
                scope_type: scope,
                tenant_id: null,
                branch_id: null,
            });
        }
    }

    for (const branchId of data.branchIds) {
        const overrideRole = data.branchRoles[branchId];
        if (overrideRole) {
            assignments.push({
                role: overrideRole,
                scope_type: 'branch',
                tenant_id: null,
                branch_id: Number(branchId),
            });
        } else {
            for (const role of data.selectedRoles) {
                if ((scopes[role] ?? 'branch') === 'branch') {
                    assignments.push({
                        role,
                        scope_type: 'branch',
                        tenant_id: null,
                        branch_id: Number(branchId),
                    });
                }
            }
        }
    }

    return assignments;
}

function submitForm() {
    if (editingUser.value) {
        userForm.put(`/admin/users/${editingUser.value.id}`, {
            onSuccess: () => {
                dialogOpen.value = false;
            },
        });
    } else {
        userForm.post('/admin/users', {
            onSuccess: () => {
                dialogOpen.value = false;
            },
        });
    }
}

function deleteUser(user: User) {
    if (!confirm(`Are you sure you want to delete "${user.name}"?`)) return;
    deletingId.value = user.id;
    deleteUserForm.delete(`/admin/users/${user.id}`, {
        onFinish: () => {
            deletingId.value = null;
        },
    });
}

function formatDate(dateStr: string | null): string {
    if (!dateStr) return 'Never';
    return new Date(dateStr).toLocaleDateString('en-US', {
        month: 'short',
        day: 'numeric',
        year: 'numeric',
    });
}

function branchName(branchId: number): string {
    return (
        props.branches.find((branch) => branch.id === branchId)?.name ??
        `Property #${branchId}`
    );
}
</script>

<template>
    <Head title="User Management" />

    <div class="mx-auto max-w-6xl space-y-6 p-6">
        <div class="flex items-center justify-between">
            <div>
                <h1 class="text-foreground text-2xl font-bold">
                    User Management
                </h1>
                <p class="text-muted-foreground mt-1">
                    Manage staff accounts and their roles
                </p>
            </div>
            <Button @click="openCreate">
                <Plus class="mr-2 h-4 w-4" />
                Create User
            </Button>
        </div>

        <!-- Search -->
        <div class="relative max-w-md">
            <Search
                class="text-muted-foreground absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2"
            />
            <Input
                v-model="search"
                placeholder="Search users..."
                class="pl-9"
            />
        </div>

        <!-- User Table -->
        <Card>
            <CardContent class="p-0">
                <div class="overflow-x-auto">
                    <table class="w-full">
                        <thead class="bg-muted/50">
                            <tr class="border-border border-b">
                                <th
                                    class="text-muted-foreground px-4 py-3 text-left text-xs font-medium uppercase"
                                >
                                    User
                                </th>
                                <th
                                    class="text-muted-foreground px-4 py-3 text-left text-xs font-medium uppercase"
                                >
                                    Role(s)
                                </th>
                                <th
                                    class="text-muted-foreground px-4 py-3 text-left text-xs font-medium uppercase"
                                >
                                    Properties
                                </th>
                                <th
                                    class="text-muted-foreground px-4 py-3 text-left text-xs font-medium uppercase"
                                >
                                    Last Login
                                </th>
                                <th
                                    class="text-muted-foreground px-4 py-3 text-right text-xs font-medium uppercase"
                                >
                                    Actions
                                </th>
                            </tr>
                        </thead>
                        <tbody class="divide-border divide-y">
                            <tr
                                v-for="user in filteredUsers"
                                :key="user.id"
                                class="hover:bg-muted/50 transition-colors"
                            >
                                <td class="px-4 py-3">
                                    <div>
                                        <div
                                            class="text-foreground font-medium"
                                        >
                                            {{ user.name }}
                                        </div>
                                        <div
                                            class="text-muted-foreground text-sm"
                                        >
                                            {{ user.email }}
                                        </div>
                                    </div>
                                </td>
                                <td class="px-4 py-3">
                                    <div class="flex flex-wrap gap-1">
                                        <Badge
                                            v-for="role in user.roles"
                                            :key="role"
                                            variant="secondary"
                                            class="text-xs"
                                        >
                                            {{ role }}
                                        </Badge>
                                        <Badge
                                            v-if="user.is_global_admin"
                                            variant="default"
                                            class="text-xs"
                                        >
                                            Global Admin
                                        </Badge>
                                    </div>
                                </td>
                                <td class="px-4 py-3">
                                    <div class="flex flex-wrap gap-1">
                                        <Badge
                                            v-for="branchId in user.branch_ids"
                                            :key="branchId"
                                            variant="outline"
                                            class="text-xs"
                                        >
                                            {{ branchName(branchId) }}
                                            <span
                                                v-if="
                                                    branchId ===
                                                    user.default_branch_id
                                                "
                                                class="text-muted-foreground"
                                            >
                                                · default
                                            </span>
                                        </Badge>
                                        <span
                                            v-if="user.branch_ids.length === 0"
                                            class="text-muted-foreground text-sm"
                                        >
                                            —
                                        </span>
                                    </div>
                                </td>
                                <td
                                    class="text-muted-foreground px-4 py-3 text-sm"
                                >
                                    {{ formatDate(user.last_login_at) }}
                                </td>
                                <td class="px-4 py-3 text-right">
                                    <div
                                        class="flex items-center justify-end gap-1"
                                    >
                                        <Button
                                            variant="ghost"
                                            size="sm"
                                            :data-testid="`edit-user-${user.id}`"
                                            @click="openEdit(user)"
                                        >
                                            <Pencil class="h-3.5 w-3.5" />
                                        </Button>
                                        <Button
                                            variant="ghost"
                                            size="sm"
                                            :disabled="deletingId === user.id"
                                            @click="deleteUser(user)"
                                        >
                                            <Loader2
                                                v-if="deletingId === user.id"
                                                class="h-3.5 w-3.5 animate-spin"
                                            />
                                            <Trash2
                                                v-else
                                                class="text-destructive h-3.5 w-3.5"
                                            />
                                        </Button>
                                    </div>
                                </td>
                            </tr>
                            <tr v-if="filteredUsers.length === 0">
                                <td
                                    colspan="5"
                                    class="text-muted-foreground px-4 py-12 text-center"
                                >
                                    No users found.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </CardContent>
        </Card>

        <!-- Create/Edit Dialog -->
        <Dialog :open="dialogOpen" @update:open="dialogOpen = $event">
            <DialogContent class="max-h-[90vh] max-w-2xl overflow-y-auto">
                <DialogHeader>
                    <DialogTitle>{{
                        editingUser ? 'Edit User' : 'Create User'
                    }}</DialogTitle>
                </DialogHeader>

                <div class="space-y-6">
                    <!-- Basic Info -->
                    <div class="grid grid-cols-2 gap-4">
                        <div class="grid gap-2">
                            <Label>Name *</Label>
                            <Input
                                v-model="userForm.name"
                                data-testid="user-name"
                                placeholder="Full name"
                            />
                        </div>
                        <div class="grid gap-2">
                            <Label>Email *</Label>
                            <Input
                                v-model="userForm.email"
                                data-testid="user-email"
                                type="email"
                                placeholder="email@example.com"
                            />
                        </div>
                        <div class="grid gap-2">
                            <Label>{{
                                editingUser
                                    ? 'New Password (leave blank to keep)'
                                    : 'Password *'
                            }}</Label>
                            <Input
                                v-model="userForm.password"
                                data-testid="user-password"
                                type="password"
                                :required="!editingUser"
                            />
                        </div>
                        <div class="grid gap-2">
                            <Label>Confirm Password</Label>
                            <Input
                                v-model="userForm.password_confirmation"
                                type="password"
                            />
                        </div>
                    </div>

                    <!-- Roles -->
                    <div class="space-y-3">
                        <Label>Role(s) *</Label>
                        <div class="flex flex-wrap gap-2">
                            <label
                                v-for="(roleName, roleId) in roles"
                                :key="roleId"
                                class="border-border hover:bg-accent flex cursor-pointer items-center gap-2 rounded-lg border px-3 py-2 text-sm transition-colors"
                                :class="{
                                    'bg-primary text-primary-foreground border-primary':
                                        userForm.selectedRoles.includes(
                                            roleName,
                                        ),
                                }"
                            >
                                <Checkbox
                                    :data-testid="`role-${roleName}`"
                                    :model-value="
                                        userForm.selectedRoles.includes(
                                            roleName,
                                        )
                                    "
                                    @update:model-value="
                                        (checked) =>
                                            toggleRole(
                                                roleName,
                                                Boolean(checked),
                                            )
                                    "
                                />
                                {{ roleName }}
                            </label>
                        </div>
                    </div>

                    <!-- Property Access -->
                    <div class="space-y-3">
                        <div class="space-y-1">
                            <Label>Assigned Properties *</Label>
                            <p class="text-muted-foreground text-xs">
                                Select one or more properties. Branch GM access
                                is limited to the selected properties.
                            </p>
                        </div>
                        <div class="flex flex-wrap gap-2">
                            <label
                                v-for="branch in branches"
                                :key="branch.id"
                                class="border-border hover:bg-accent flex cursor-pointer items-center gap-2 rounded-lg border px-3 py-2 text-sm transition-colors"
                                :class="{
                                    'bg-primary text-primary-foreground border-primary':
                                        userForm.branchIds.includes(branch.id),
                                }"
                            >
                                <Checkbox
                                    :data-testid="`property-${branch.id}`"
                                    :model-value="
                                        userForm.branchIds.includes(branch.id)
                                    "
                                    @update:model-value="
                                        (checked) =>
                                            toggleBranch(
                                                branch.id,
                                                Boolean(checked),
                                            )
                                    "
                                />
                                {{ branch.name }}
                            </label>
                        </div>
                    </div>

                    <!-- Default Branch -->
                    <div
                        v-if="userForm.branchIds.length > 0"
                        class="grid gap-2"
                    >
                        <Label>Default Property *</Label>
                        <Select v-model="userForm.defaultBranchId">
                            <SelectTrigger class="w-full">
                                <SelectValue
                                    placeholder="Select default property"
                                />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem
                                    v-for="branchId in userForm.branchIds"
                                    :key="branchId"
                                    :value="String(branchId)"
                                >
                                    {{
                                        branches.find((b) => b.id === branchId)
                                            ?.name
                                    }}
                                </SelectItem>
                            </SelectContent>
                        </Select>
                    </div>

                    <!-- Per-Branch Role Overrides -->
                    <div
                        v-if="userForm.branchIds.length > 0"
                        class="space-y-2 rounded-lg border p-3"
                    >
                        <Label class="text-xs uppercase"
                            >Per-Property Role Assignment (Optional)</Label
                        >
                        <div
                            v-for="branchId in userForm.branchIds"
                            :key="branchId"
                            class="flex items-center justify-between gap-3"
                        >
                            <span class="text-sm font-medium">
                                {{
                                    branches.find((b) => b.id === branchId)
                                        ?.name
                                }}
                            </span>
                            <Select
                                :model-value="
                                    userForm.branchRoles[branchId] ?? ''
                                "
                                @update:model-value="
                                    (val) =>
                                        (userForm.branchRoles[branchId] =
                                            String(val ?? ''))
                                "
                            >
                                <SelectTrigger class="w-52">
                                    <SelectValue
                                        placeholder="Use selected roles"
                                    />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem
                                        v-for="(roleName, roleId) in roles"
                                        :key="roleId"
                                        :value="roleName"
                                    >
                                        {{ roleName }}
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                        </div>
                    </div>

                    <!-- Global Admin Toggle -->
                    <label
                        v-if="canGrantPlatformAdmin"
                        class="flex items-center gap-2 text-sm"
                    >
                        <Checkbox v-model="userForm.is_global_admin" />
                        <span class="text-muted-foreground"
                            >Global Admin (full system access)</span
                        >
                    </label>
                </div>

                <DialogFooter>
                    <Button variant="outline" @click="dialogOpen = false"
                        >Cancel</Button
                    >
                    <Button
                        data-testid="user-submit"
                        :disabled="
                            userForm.processing ||
                            !userForm.name ||
                            !userForm.email ||
                            userForm.selectedRoles.length === 0 ||
                            userForm.branchIds.length === 0
                        "
                        @click="submitForm"
                    >
                        <Loader2
                            v-if="userForm.processing"
                            class="mr-2 h-4 w-4 animate-spin"
                        />
                        {{ editingUser ? 'Save Changes' : 'Create User' }}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </div>
</template>
