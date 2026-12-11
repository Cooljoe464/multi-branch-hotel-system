<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import { Link2, Pencil, Plus, Trash2 } from '@lucide/vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Dialog,
    DialogContent,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import Heading from '@/components/Heading.vue';

type Provider = {
    id: number;
    provider: string;
    driver: string;
    property_id_external: string | null;
    is_active: boolean;
    has_api_key: boolean;
    has_api_secret: boolean;
    last_sync_at: string | null;
};

const props = defineProps<{
    providers: Provider[];
    drivers: string[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: '/dashboard' },
            { title: 'Channel manager', href: '/settings/channel-manager' },
        ],
    },
});

const providerLabels: Record<string, string> = {
    booking_com: 'Booking.com',
    expedia: 'Expedia',
    airbnb: 'Airbnb',
    agoda: 'Agoda',
    siteminder: 'SiteMinder',
    rategain: 'RateGain',
    cloudbeds: 'Cloudbeds',
    channex: 'Channex',
};

function providerLabel(provider: string): string {
    return (
        providerLabels[provider] ??
        provider.replace(/_/g, ' ').replace(/\b\w/g, (c) => c.toUpperCase())
    );
}

const dialogOpen = ref(false);
const editingProvider = ref<Provider | null>(null);

const form = useForm({
    provider: '',
    driver: 'log',
    property_id_external: '',
    api_key: '',
    api_secret: '',
    is_active: true,
});

function openCreate(): void {
    editingProvider.value = null;
    form.clearErrors();
    form.provider = '';
    form.driver = 'log';
    form.property_id_external = '';
    form.api_key = '';
    form.api_secret = '';
    form.is_active = true;
    dialogOpen.value = true;
}

function openEdit(provider: Provider): void {
    editingProvider.value = provider;
    form.clearErrors();
    form.provider = provider.provider;
    form.driver = provider.driver;
    form.property_id_external = provider.property_id_external ?? '';
    form.api_key = '';
    form.api_secret = '';
    form.is_active = provider.is_active;
    dialogOpen.value = true;
}

function submit(): void {
    if (editingProvider.value) {
        form.put(`/settings/channel-manager/${editingProvider.value.id}`, {
            preserveScroll: true,
            onSuccess: () => {
                dialogOpen.value = false;
            },
        });

        return;
    }

    form.post('/settings/channel-manager', {
        preserveScroll: true,
        onSuccess: () => {
            dialogOpen.value = false;
        },
    });
}

function remove(provider: Provider): void {
    if (
        !confirm(
            `Remove ${providerLabel(provider.provider)} from this property?`,
        )
    ) {
        return;
    }

    router.delete(`/settings/channel-manager/${provider.id}`, {
        preserveScroll: true,
    });
}
</script>

<template>
    <Head title="Channel manager settings" />

    <div class="space-y-6">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <Heading
                variant="small"
                title="Channel manager"
                description="Connect the property to OTAs and configure credentials, mappings and synchronisation."
            />
            <Button @click="openCreate">
                <Plus class="mr-1 size-4" /> Add provider
            </Button>
        </div>

        <div
            v-if="props.providers.length === 0"
            class="border-border text-muted-foreground rounded-lg border border-dashed p-8 text-center text-sm"
        >
            No channel providers configured for this property yet.
        </div>

        <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
            <div
                v-for="provider in props.providers"
                :key="provider.id"
                class="border-border bg-card rounded-lg border p-4 shadow-sm"
            >
                <div class="mb-3 flex items-start justify-between gap-2">
                    <div>
                        <div
                            class="text-foreground flex items-center gap-2 font-semibold"
                        >
                            <Link2 class="text-muted-foreground size-4" />
                            {{ providerLabel(provider.provider) }}
                        </div>
                        <p class="text-muted-foreground mt-1 text-xs">
                            Driver: {{ provider.driver }}
                        </p>
                    </div>
                    <Badge
                        :class="
                            provider.is_active
                                ? 'bg-green-100 text-green-800 dark:bg-green-900 dark:text-green-300'
                                : 'bg-muted text-muted-foreground'
                        "
                        variant="outline"
                    >
                        {{ provider.is_active ? 'Active' : 'Inactive' }}
                    </Badge>
                </div>

                <dl class="text-muted-foreground space-y-1 text-xs">
                    <div class="flex justify-between gap-2">
                        <dt>Property ID</dt>
                        <dd class="text-foreground">
                            {{ provider.property_id_external || '—' }}
                        </dd>
                    </div>
                    <div class="flex justify-between gap-2">
                        <dt>API key</dt>
                        <dd class="text-foreground">
                            {{ provider.has_api_key ? 'Stored' : 'Missing' }}
                        </dd>
                    </div>
                    <div class="flex justify-between gap-2">
                        <dt>API secret</dt>
                        <dd class="text-foreground">
                            {{ provider.has_api_secret ? 'Stored' : 'Missing' }}
                        </dd>
                    </div>
                    <div class="flex justify-between gap-2">
                        <dt>Last sync</dt>
                        <dd class="text-foreground">
                            {{
                                provider.last_sync_at
                                    ? new Date(
                                          provider.last_sync_at,
                                      ).toLocaleString()
                                    : 'Never'
                            }}
                        </dd>
                    </div>
                </dl>

                <div class="mt-4 flex justify-end gap-1">
                    <Button
                        variant="ghost"
                        size="sm"
                        @click="openEdit(provider)"
                    >
                        <Pencil class="size-3.5" /> Edit
                    </Button>
                    <Button
                        variant="ghost"
                        size="sm"
                        class="text-destructive"
                        @click="remove(provider)"
                    >
                        <Trash2 class="size-3.5" /> Remove
                    </Button>
                </div>
            </div>
        </div>

        <Dialog v-model:open="dialogOpen">
            <DialogContent class="sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>
                        {{
                            editingProvider
                                ? 'Edit channel provider'
                                : 'Add channel provider'
                        }}
                    </DialogTitle>
                </DialogHeader>

                <div class="space-y-4">
                    <div class="grid gap-2">
                        <Label for="provider-name">Provider</Label>
                        <Input
                            id="provider-name"
                            v-model="form.provider"
                            placeholder="booking_com"
                        />
                        <p class="text-muted-foreground text-xs">
                            Lowercase identifier, e.g. booking_com, expedia or
                            airbnb.
                        </p>
                    </div>

                    <div class="grid gap-2">
                        <Label>Driver</Label>
                        <Select v-model="form.driver">
                            <SelectTrigger class="w-full">
                                <SelectValue placeholder="Select driver" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem
                                    v-for="driver in props.drivers"
                                    :key="driver"
                                    :value="driver"
                                >
                                    {{ driver }}
                                </SelectItem>
                            </SelectContent>
                        </Select>
                    </div>

                    <div class="grid gap-2">
                        <Label for="provider-property-id">Property ID</Label>
                        <Input
                            id="provider-property-id"
                            v-model="form.property_id_external"
                            placeholder="External property identifier"
                        />
                    </div>

                    <div class="grid gap-2">
                        <Label for="provider-api-key">
                            API key
                            <span
                                v-if="editingProvider?.has_api_key"
                                class="text-muted-foreground"
                                >(stored)</span
                            >
                        </Label>
                        <Input
                            id="provider-api-key"
                            v-model="form.api_key"
                            type="password"
                            :placeholder="
                                editingProvider?.has_api_key
                                    ? 'Leave blank to keep the stored key'
                                    : 'API key'
                            "
                        />
                    </div>

                    <div class="grid gap-2">
                        <Label for="provider-api-secret">
                            API secret
                            <span
                                v-if="editingProvider?.has_api_secret"
                                class="text-muted-foreground"
                                >(stored)</span
                            >
                        </Label>
                        <Input
                            id="provider-api-secret"
                            v-model="form.api_secret"
                            type="password"
                            :placeholder="
                                editingProvider?.has_api_secret
                                    ? 'Leave blank to keep the stored secret'
                                    : 'API secret'
                            "
                        />
                    </div>

                    <label class="flex items-center gap-2 text-sm">
                        <input v-model="form.is_active" type="checkbox" />
                        Provider is active
                    </label>
                </div>

                <DialogFooter>
                    <Button variant="outline" @click="dialogOpen = false">
                        Cancel
                    </Button>
                    <Button :disabled="form.processing" @click="submit">
                        {{ editingProvider ? 'Save changes' : 'Add provider' }}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </div>
</template>
