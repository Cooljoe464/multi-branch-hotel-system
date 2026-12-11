<script setup lang="ts">
import { Head, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import ChartCard from '@/components/analytics/ChartCard.vue';

interface InviteRow {
    id: number;
    token: string;
    email: string;
    branch: string | null;
    role: string | null;
    status: string;
    expires_at: string | null;
}

const page = usePage();
const invites = computed<InviteRow[]>(
    () => (page.props.invites ?? []) as InviteRow[],
);
const tenant = computed<{ id: number; name: string } | null>(
    () => (page.props.tenant ?? null) as { id: number; name: string } | null,
);

const inviteEmail = ref('');
const inviteRole = ref('');
const inviteExpiresAt = ref('');

const inviteForm = useForm({
    email: '',
    role: '',
    expires_at: '',
});
const revokeForm = useForm();

function createInvite(): void {
    if (tenant.value === null) {
        return;
    }

    inviteForm.email = inviteEmail.value;
    inviteForm.role = inviteRole.value;
    inviteForm.expires_at = inviteExpiresAt.value;
    inviteForm.transform((data) => ({
        email: data.email,
        role: data.role || null,
        expires_at: data.expires_at || null,
    }));
    inviteForm.post(`/platform/tenants/${tenant.value.id}/invites`);
}

function revokeInvite(invite: InviteRow): void {
    if (tenant.value === null) {
        return;
    }

    revokeForm.delete(
        `/platform/tenants/${tenant.value.id}/invites/${invite.id}`,
    );
}
</script>

<template>
    <Head title="Invites" />

    <div class="flex h-full flex-1 flex-col gap-6 p-4 md:p-6">
        <div
            class="border-border/60 flex flex-col justify-between gap-4 border-b pb-4 sm:flex-row sm:items-center"
        >
            <div>
                <h1 class="text-foreground text-2xl font-bold tracking-tight">
                    Invites
                </h1>
                <p class="text-muted-foreground mt-0.5 text-sm">
                    Invite prospective property users. Access is granted only
                    through a valid invite.
                </p>
            </div>
            <span
                v-if="tenant"
                class="bg-muted/70 text-muted-foreground border-border/60 inline-flex items-center self-start rounded-full border px-3 py-1 text-xs font-medium sm:self-auto"
            >
                {{ tenant.name }}
            </span>
        </div>

        <ChartCard
            title="Invite a user"
            subtitle="Send an onboarding invitation to a property team member"
            class="delay-75"
        >
            <form
                class="grid gap-4 pt-1 sm:grid-cols-3"
                @submit.prevent="createInvite"
            >
                <div class="grid gap-2">
                    <Label for="invite-email">Email</Label>
                    <Input
                        id="invite-email"
                        v-model="inviteEmail"
                        type="email"
                        placeholder="frontdesk@example.com"
                    />
                </div>
                <div class="grid gap-2">
                    <Label for="invite-role">Role</Label>
                    <Input
                        id="invite-role"
                        v-model="inviteRole"
                        type="text"
                        placeholder="Front Desk"
                    />
                </div>
                <div class="grid gap-2">
                    <Label for="invite-expires-at">Expires at</Label>
                    <Input
                        id="invite-expires-at"
                        v-model="inviteExpiresAt"
                        type="datetime-local"
                    />
                </div>
                <div class="sm:col-span-3">
                    <Button
                        type="submit"
                        class="w-full sm:w-auto"
                        :disabled="inviteForm.processing"
                    >
                        Send invite
                    </Button>
                </div>
            </form>
        </ChartCard>

        <ChartCard
            title="Invites"
            subtitle="Active and historical invitations for this tenant"
            class="delay-150"
        >
            <div
                v-if="invites.length === 0"
                class="text-muted-foreground py-8 text-sm"
            >
                No invites have been sent for this tenant yet.
            </div>

            <template v-else>
                <!-- Desktop Table -->
                <div class="hidden overflow-x-auto md:block">
                    <table class="w-full text-left text-sm">
                        <thead
                            class="text-muted-foreground border-b text-xs uppercase"
                        >
                            <tr>
                                <th class="py-2.5 pr-4 font-medium">Email</th>
                                <th class="py-2.5 pr-4 font-medium">Branch</th>
                                <th class="py-2.5 pr-4 font-medium">Role</th>
                                <th class="py-2.5 pr-4 font-medium">Status</th>
                                <th class="py-2.5 pr-4 font-medium">Expires</th>
                                <th class="py-2.5 text-right font-medium">
                                    Actions
                                </th>
                            </tr>
                        </thead>
                        <tbody class="divide-border/60 divide-y">
                            <tr v-for="invite in invites" :key="invite.id">
                                <td class="py-3 pr-4 font-medium">
                                    {{ invite.email }}
                                </td>
                                <td class="text-muted-foreground py-3 pr-4">
                                    {{ invite.branch ?? '—' }}
                                </td>
                                <td class="text-muted-foreground py-3 pr-4">
                                    {{ invite.role ?? '—' }}
                                </td>
                                <td class="py-3 pr-4">
                                    <Badge variant="outline">{{
                                        invite.status
                                    }}</Badge>
                                </td>
                                <td
                                    class="text-muted-foreground py-3 pr-4 text-xs tabular-nums"
                                >
                                    {{
                                        invite.expires_at
                                            ? new Date(
                                                  invite.expires_at,
                                              ).toLocaleDateString()
                                            : '—'
                                    }}
                                </td>
                                <td class="py-3 text-right">
                                    <Button
                                        v-if="invite.status === 'pending'"
                                        size="sm"
                                        variant="destructive"
                                        :disabled="revokeForm.processing"
                                        @click="revokeInvite(invite)"
                                    >
                                        Revoke
                                    </Button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Mobile Cards -->
                <div class="grid gap-3 md:hidden">
                    <div
                        v-for="invite in invites"
                        :key="invite.id"
                        class="border-border/60 bg-muted/20 space-y-2.5 rounded-xl border p-3.5"
                    >
                        <div class="flex items-start justify-between gap-2">
                            <p
                                class="text-foreground truncate text-sm font-semibold"
                            >
                                {{ invite.email }}
                            </p>
                            <Badge variant="outline">{{ invite.status }}</Badge>
                        </div>
                        <div class="grid grid-cols-3 gap-2 text-xs">
                            <div>
                                <p class="text-muted-foreground">Branch</p>
                                <p class="text-foreground font-medium">
                                    {{ invite.branch ?? '—' }}
                                </p>
                            </div>
                            <div>
                                <p class="text-muted-foreground">Role</p>
                                <p class="text-foreground font-medium">
                                    {{ invite.role ?? '—' }}
                                </p>
                            </div>
                            <div>
                                <p class="text-muted-foreground">Expires</p>
                                <p
                                    class="text-foreground font-medium tabular-nums"
                                >
                                    {{
                                        invite.expires_at
                                            ? new Date(
                                                  invite.expires_at,
                                              ).toLocaleDateString()
                                            : '—'
                                    }}
                                </p>
                            </div>
                        </div>
                        <Button
                            v-if="invite.status === 'pending'"
                            size="sm"
                            variant="destructive"
                            class="w-full"
                            :disabled="revokeForm.processing"
                            @click="revokeInvite(invite)"
                        >
                            Revoke
                        </Button>
                    </div>
                </div>
            </template>
        </ChartCard>
    </div>
</template>
