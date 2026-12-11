<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import { Button } from '@/components/ui/button';
import { Badge } from '@/components/ui/badge';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { ShieldCheck, CheckCircle2, XCircle, Loader2 } from '@lucide/vue';

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: '/dashboard' },
            { title: 'Tax & Compliance', href: '/settings/tax-compliance' },
        ],
    },
});

const props = defineProps<{
    preferred_provider: string;
    afri_invoice: {
        has_api_key: boolean;
        service_id: string;
        environment: string;
        is_ready: boolean;
    };
    firs: {
        has_api_key: boolean;
        is_ready: boolean;
    };
}>();

const preferredProvider = ref(props.preferred_provider);
const afriApiKey = ref('');
const afriServiceId = ref(props.afri_invoice.service_id);
const afriEnv = ref(props.afri_invoice.environment);

const testing = ref(false);
const testResult = ref<{
    ok: boolean;
    message: string;
    merchant_name?: string;
} | null>(null);

const saveForm = useForm({
    preferred_provider: props.preferred_provider,
    afri_invoice_api_key: afriApiKey.value,
    afri_invoice_service_id: afriServiceId.value,
    afri_invoice_environment: afriEnv.value,
});

const save = () => {
    saveForm.preferred_provider = preferredProvider.value;
    saveForm.afri_invoice_api_key = afriApiKey.value;
    saveForm.afri_invoice_service_id = afriServiceId.value;
    saveForm.afri_invoice_environment = afriEnv.value;
    saveForm.put('/settings/tax-compliance', {
        preserveScroll: true,
    });
};

const runTest = async () => {
    testing.value = true;
    testResult.value = null;

    try {
        const response = await fetch('/settings/tax-compliance/test', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN':
                    (
                        document.querySelector(
                            'meta[name="csrf-token"]',
                        ) as HTMLMetaElement
                    )?.content || '',
            },
            body: JSON.stringify({
                api_key: afriApiKey.value || undefined,
                service_id: afriServiceId.value || undefined,
                environment: afriEnv.value || undefined,
            }),
        });

        const data = await response.json();
        testResult.value = data;
    } catch (e) {
        testResult.value = {
            ok: false,
            message:
                e instanceof Error
                    ? e.message
                    : 'Network error executing diagnostic test.',
        };
    } finally {
        testing.value = false;
    }
};
</script>

<template>
    <div class="max-w-4xl space-y-6">
        <Head title="Tax & NRS E-Invoicing Compliance" />

        <div class="flex items-center justify-between border-b pb-5">
            <div>
                <h1 class="text-2xl font-bold tracking-tight">
                    Tax & NRS E-Invoicing
                </h1>
                <p class="text-muted-foreground mt-1 text-sm">
                    Manage accredited NRS System Integrator (Afri Invoice)
                    credentials for B2B pre-clearance and B2C fiscal reporting.
                </p>
            </div>
            <div class="flex items-center gap-2">
                <Badge
                    :variant="afri_invoice.is_ready ? 'default' : 'destructive'"
                    class="flex items-center gap-1.5"
                >
                    <ShieldCheck class="h-3.5 w-3.5" />
                    {{
                        afri_invoice.is_ready
                            ? 'NRS Ready'
                            : 'Configuration Required'
                    }}
                </Badge>
            </div>
        </div>

        <div class="bg-card space-y-6 rounded-lg border p-6">
            <div class="space-y-4">
                <h2 class="text-lg font-semibold">
                    Primary E-Invoicing Provider
                </h2>
                <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                    <div
                        class="cursor-pointer rounded-lg border p-4 transition-colors"
                        :class="
                            preferredProvider === 'afri_invoice'
                                ? 'border-primary bg-primary/5'
                                : 'hover:border-border'
                        "
                        @click="preferredProvider = 'afri_invoice'"
                    >
                        <div class="flex items-center justify-between">
                            <span class="font-medium"
                                >Afri Invoice (Accredited SI + APP)</span
                            >
                            <span
                                v-if="preferredProvider === 'afri_invoice'"
                                class="bg-primary text-primary-foreground rounded px-2 py-0.5 text-xs"
                                >Active</span
                            >
                        </div>
                        <p class="text-muted-foreground mt-2 text-xs">
                            Official NRS accredited access point provider.
                            Supports real-time B2B pre-clearance and automated
                            B2C reporting.
                        </p>
                    </div>

                    <div
                        class="cursor-pointer rounded-lg border p-4 transition-colors"
                        :class="
                            preferredProvider === 'firs'
                                ? 'border-primary bg-primary/5'
                                : 'hover:border-border'
                        "
                        @click="preferredProvider = 'firs'"
                    >
                        <div class="flex items-center justify-between">
                            <span class="font-medium">Direct FIRS API</span>
                            <span
                                v-if="preferredProvider === 'firs'"
                                class="bg-primary text-primary-foreground rounded px-2 py-0.5 text-xs"
                                >Active</span
                            >
                        </div>
                        <p class="text-muted-foreground mt-2 text-xs">
                            Direct legacy FIRS portal transmission endpoint.
                        </p>
                    </div>
                </div>
            </div>

            <div class="space-y-4 border-t pt-6">
                <div class="flex items-center justify-between">
                    <div>
                        <h3 class="font-medium">
                            Afri Invoice Tenant Credentials
                        </h3>
                        <p class="text-muted-foreground text-xs">
                            Self-service credentials issued from your Afri
                            Invoice hotel dashboard.
                        </p>
                    </div>
                    <Badge variant="outline">{{
                        afri_invoice.has_api_key
                            ? 'Encrypted Secret Stored'
                            : 'Not Configured'
                    }}</Badge>
                </div>

                <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                    <div class="space-y-2">
                        <Label for="afriServiceId">NRS Service ID</Label>
                        <Input
                            id="afriServiceId"
                            v-model="afriServiceId"
                            placeholder="e.g. SRV-NG-00912"
                        />
                        <p class="text-muted-foreground text-xs">
                            Provided by Afri Invoice / NRS portal for this
                            property.
                        </p>
                    </div>

                    <div class="space-y-2">
                        <Label for="afriEnv">Environment</Label>
                        <select
                            id="afriEnv"
                            v-model="afriEnv"
                            class="border-input focus-visible:ring-ring flex h-9 w-full rounded-md border bg-transparent px-3 py-1 text-sm shadow-sm transition-colors focus-visible:ring-1 focus-visible:outline-none"
                        >
                            <option value="sandbox">
                                Sandbox (Testing / Staging)
                            </option>
                            <option value="live">
                                Live (Production NRS Clearance)
                            </option>
                        </select>
                        <p class="text-muted-foreground text-xs">
                            Always verify sandbox transactions before switching
                            to Live.
                        </p>
                    </div>
                </div>

                <div class="space-y-2">
                    <Label for="afriApiKey">Afri Invoice API Secret Key</Label>
                    <Input
                        id="afriApiKey"
                        v-model="afriApiKey"
                        type="password"
                        placeholder="Paste new secret key to update..."
                    />
                    <p class="text-muted-foreground text-xs">
                        Key is sealed with AES-256 GCM in branch secrets and
                        never displayed back in plaintext.
                    </p>
                </div>
            </div>

            <!-- Diagnostics -->
            <div class="space-y-4 border-t pt-6">
                <div class="flex items-center justify-between">
                    <div>
                        <h3 class="font-medium">Gateway Diagnostics</h3>
                        <p class="text-muted-foreground text-xs">
                            Verify live connectivity, certificate handshake, and
                            merchant identification.
                        </p>
                    </div>
                    <Button
                        type="button"
                        variant="outline"
                        :disabled="testing"
                        @click="runTest"
                    >
                        <Loader2
                            v-if="testing"
                            class="mr-2 h-4 w-4 animate-spin"
                        />
                        Test Connection
                    </Button>
                </div>

                <div
                    v-if="testResult"
                    class="rounded-lg border p-4 text-sm"
                    :class="
                        testResult.ok
                            ? 'border-green-200 bg-green-50 text-green-900 dark:border-green-800 dark:bg-green-950 dark:text-green-100'
                            : 'border-red-200 bg-red-50 text-red-900 dark:border-red-800 dark:bg-red-950 dark:text-red-100'
                    "
                >
                    <div class="flex items-center gap-2 font-medium">
                        <CheckCircle2
                            v-if="testResult.ok"
                            class="h-4 w-4 text-green-600 dark:text-green-400"
                        />
                        <XCircle
                            v-else
                            class="h-4 w-4 text-red-600 dark:text-red-400"
                        />
                        <span>{{
                            testResult.ok
                                ? 'Connection Verified'
                                : 'Connection Failed'
                        }}</span>
                    </div>
                    <p class="mt-1 text-xs">{{ testResult.message }}</p>
                    <div
                        v-if="testResult.merchant_name"
                        class="mt-2 text-xs font-semibold"
                    >
                        Registered Merchant: {{ testResult.merchant_name }}
                    </div>
                </div>
            </div>

            <div class="flex justify-end gap-3 border-t pt-6">
                <Button :disabled="saveForm.processing" @click="save">
                    <Loader2
                        v-if="saveForm.processing"
                        class="mr-2 h-4 w-4 animate-spin"
                    />
                    Save Settings
                </Button>
            </div>
        </div>
    </div>
</template>
