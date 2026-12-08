<script setup lang="ts">
import { ref, computed, watch } from 'vue';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { BookOpen, Check, Copy, Globe } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Badge } from '@/components/ui/badge';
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

interface Consumer {
    id: number;
    name: string;
    branch_id: number | null;
    branch_name: string | null;
    branch_ids: number[];
    scopes: string[];
    webhook_url: string | null;
    has_webhook_secret: boolean;
    grace_active: boolean;
    is_active: boolean;
    tokens_count: number;
}

interface Delivery {
    id: number;
    consumer_name: string;
    event: string;
    status: string;
    attempts: number;
    last_error: string | null;
    created_at: string | null;
}

interface Branch {
    id: number;
    name: string;
}

const props = defineProps<{
    consumers: Consumer[];
    deliveries: Delivery[];
    scopes: string[];
    branches: Branch[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: '/dashboard' },
            { title: 'Developers', href: '/developers' },
        ],
    },
});

interface WebsiteIntegrationKit {
    consumer_name: string;
    branch_id: number;
    branch_name: string;
    token: string;
    webhook_secret: string | null;
    base_url: string;
}

const page = usePage();
const flashToken = computed(
    () =>
        (page.props.flash as Record<string, unknown> | undefined)?.token as
            | string
            | undefined,
);
const websiteIntegrationKit = computed(
    () =>
        (page.props.flash as Record<string, unknown> | undefined)
            ?.websiteIntegration as WebsiteIntegrationKit | undefined,
);

const showWebsiteModal = ref(false);
const showKitModal = ref(false);
const copiedField = ref<string | null>(null);

watch(
    websiteIntegrationKit,
    (kit) => {
        if (kit) {
            showKitModal.value = true;
        }
    },
    { immediate: true },
);

const websiteForm = useForm({
    branch_id: props.branches[0]?.id ? String(props.branches[0].id) : '',
    website_name: '',
    webhook_url: '',
});

const submitWebsiteIntegration = () => {
    websiteForm
        .transform((data) => ({
            branch_id: Number(data.branch_id),
            website_name: data.website_name || null,
            webhook_url: data.webhook_url || null,
        }))
        .post('/developers/website-integration', {
            onSuccess: () => {
                showWebsiteModal.value = false;
                websiteForm.reset('website_name', 'webhook_url');
            },
        });
};

async function copyKitValue(key: string, value: string): Promise<void> {
    if (typeof navigator !== 'undefined' && navigator.clipboard) {
        await navigator.clipboard.writeText(value);
        copiedField.value = key;
        setTimeout(() => {
            if (copiedField.value === key) {
                copiedField.value = null;
            }
        }, 1800);
    }
}

const websiteFetchSnippet = computed(() => {
    const kit = websiteIntegrationKit.value;
    if (!kit) return '';
    return `// 1. Check availability
const res = await fetch('${kit.base_url}/availability?room_type_id=1&check_in=2026-12-10&check_out=2026-12-12', {
  headers: {
    'Authorization': 'Bearer ${kit.token}',
    'X-Branch-Id': '${kit.branch_id}',
    'Accept': 'application/json'
  }
});

// 2. Create reservation
const booking = await fetch('${kit.base_url}/reservations', {
  method: 'POST',
  headers: {
    'Authorization': 'Bearer ${kit.token}',
    'X-Branch-Id': '${kit.branch_id}',
    'X-Idempotency-Key': crypto.randomUUID(),
    'Content-Type': 'application/json',
    'Accept': 'application/json'
  },
  body: JSON.stringify({ /* guest & room payload */ })
});`;
});

const showModal = ref(false);
const form = useForm({
    name: '',
    branch_id: '',
    branch_ids: [] as string[],
    scopes: [] as string[],
    webhook_url: '',
});

const toggleScope = (scope: string) => {
    form.scopes = form.scopes.includes(scope)
        ? form.scopes.filter((s) => s !== scope)
        : [...form.scopes, scope];
};

const toggleBranch = (id: string) => {
    form.branch_ids = form.branch_ids.includes(id)
        ? form.branch_ids.filter((b) => b !== id)
        : [...form.branch_ids, id];
};

const submit = () => {
    form.transform((data) => ({
        name: data.name,
        branch_id: data.branch_id !== '' ? parseInt(data.branch_id) : null,
        branch_ids: data.branch_ids.map((b) => parseInt(b)),
        scopes: data.scopes,
        webhook_url: data.webhook_url !== '' ? data.webhook_url : null,
    }));
    form.post('/developers/consumers', {
        onSuccess: () => {
            showModal.value = false;
            form.reset();
        },
    });
};

const issueTokenForm = useForm();
const rotateForm = useForm();
const toggleForm = useForm();
const replayForm = useForm();

const issueToken = (id: number) =>
    issueTokenForm.post(`/developers/consumers/${id}/tokens`);
const rotate = (id: number) =>
    rotateForm.post(`/developers/consumers/${id}/rotate`);
const toggle = (id: number) =>
    toggleForm.post(`/developers/consumers/${id}/toggle`);
const replay = (id: number) =>
    replayForm.post(`/developers/deliveries/${id}/replay`);

const statusClass = (status: string) =>
    status === 'delivered'
        ? 'bg-green-100 text-green-800 dark:bg-green-900 dark:text-green-200'
        : status === 'failed'
          ? 'bg-red-100 text-red-800 dark:bg-red-900 dark:text-red-200'
          : 'bg-yellow-100 text-yellow-800 dark:bg-yellow-900 dark:text-yellow-200';
</script>

<template>
    <Head title="Developers" />
    <div class="p-6">
        <div
            class="mb-6 flex flex-col justify-between gap-4 sm:flex-row sm:items-center"
        >
            <h1 class="text-foreground text-2xl font-bold">API Consumers</h1>
            <div class="flex flex-wrap items-center gap-2">
                <Link
                    href="/developer/docs"
                    class="border-border bg-background hover:bg-muted inline-flex items-center gap-1.5 rounded-md border px-3 py-2 text-sm font-medium transition-colors"
                >
                    <BookOpen class="h-4 w-4" />
                    <span>API Docs</span>
                </Link>
                <Button
                    variant="outline"
                    @click="showWebsiteModal = true"
                >
                    <Globe class="mr-1.5 h-4 w-4" />
                    1-Click Website Integration
                </Button>
                <Button @click="showModal = true">New Consumer</Button>
            </div>
        </div>

        <div
            v-if="flashToken"
            class="mb-6 rounded-lg border border-amber-300 bg-amber-50 p-4 dark:border-amber-800 dark:bg-amber-950/30"
        >
            <p class="text-foreground mb-1 text-sm font-medium">
                Copy this token now — it is shown once:
            </p>
            <p class="text-foreground font-mono text-sm break-all">
                {{ flashToken }}
            </p>
        </div>

        <div class="border-border mb-8 rounded-lg border">
            <table class="w-full caption-bottom text-sm">
                <thead class="bg-muted/50">
                    <tr>
                        <th
                            class="text-muted-foreground h-12 px-4 text-left font-medium"
                        >
                            Name
                        </th>
                        <th
                            class="text-muted-foreground h-12 px-4 text-left font-medium"
                        >
                            Scope
                        </th>
                        <th
                            class="text-muted-foreground h-12 px-4 text-left font-medium"
                        >
                            Scopes
                        </th>
                        <th
                            class="text-muted-foreground h-12 px-4 text-left font-medium"
                        >
                            Webhook
                        </th>
                        <th
                            class="text-muted-foreground h-12 px-4 text-left font-medium"
                        >
                            Tokens
                        </th>
                        <th
                            class="text-muted-foreground h-12 px-4 text-left font-medium"
                        >
                            Status
                        </th>
                        <th
                            class="text-muted-foreground h-12 px-4 text-right font-medium"
                        >
                            Actions
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="c in consumers"
                        :key="c.id"
                        class="border-border hover:bg-muted/50 border-t"
                    >
                        <td class="text-foreground p-4 font-medium">
                            {{ c.name }}
                        </td>
                        <td class="text-muted-foreground p-4">
                            {{
                                c.branch_name ??
                                (c.branch_ids.length > 0
                                    ? `${c.branch_ids.length} properties`
                                    : '—')
                            }}
                        </td>
                        <td class="p-4">
                            <div class="flex max-w-xs flex-wrap gap-1">
                                <Badge
                                    v-for="s in c.scopes"
                                    :key="s"
                                    variant="outline"
                                    class="text-xs"
                                    >{{ s }}</Badge
                                >
                            </div>
                        </td>
                        <td class="text-muted-foreground p-4">
                            <span class="block max-w-48 truncate text-xs">{{
                                c.webhook_url ?? '—'
                            }}</span>
                            <span v-if="c.has_webhook_secret" class="text-xs"
                                >secret ✓<span
                                    v-if="c.grace_active"
                                    class="text-amber-600"
                                >
                                    + grace</span
                                ></span
                            >
                        </td>
                        <td class="text-muted-foreground p-4">
                            {{ c.tokens_count }}
                        </td>
                        <td class="p-4">
                            <Badge variant="outline">{{
                                c.is_active ? 'active' : 'disabled'
                            }}</Badge>
                        </td>
                        <td class="p-4">
                            <div class="flex justify-end gap-2">
                                <Button
                                    size="sm"
                                    variant="outline"
                                    @click="issueToken(c.id)"
                                    >Token</Button
                                >
                                <Button
                                    size="sm"
                                    variant="outline"
                                    @click="rotate(c.id)"
                                    >Rotate</Button
                                >
                                <Button
                                    size="sm"
                                    variant="outline"
                                    @click="toggle(c.id)"
                                    >{{
                                        c.is_active ? 'Disable' : 'Enable'
                                    }}</Button
                                >
                            </div>
                        </td>
                    </tr>
                    <tr v-if="consumers.length === 0">
                        <td
                            colspan="7"
                            class="text-muted-foreground p-4 text-center"
                        >
                            No consumers yet.
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <h2 class="text-foreground mb-4 text-xl font-bold">
            Webhook Deliveries
        </h2>
        <div class="border-border rounded-lg border">
            <table class="w-full caption-bottom text-sm">
                <thead class="bg-muted/50">
                    <tr>
                        <th
                            class="text-muted-foreground h-12 px-4 text-left font-medium"
                        >
                            ID
                        </th>
                        <th
                            class="text-muted-foreground h-12 px-4 text-left font-medium"
                        >
                            Consumer
                        </th>
                        <th
                            class="text-muted-foreground h-12 px-4 text-left font-medium"
                        >
                            Event
                        </th>
                        <th
                            class="text-muted-foreground h-12 px-4 text-left font-medium"
                        >
                            Status
                        </th>
                        <th
                            class="text-muted-foreground h-12 px-4 text-left font-medium"
                        >
                            Attempts
                        </th>
                        <th
                            class="text-muted-foreground h-12 px-4 text-left font-medium"
                        >
                            Error
                        </th>
                        <th
                            class="text-muted-foreground h-12 px-4 text-right font-medium"
                        >
                            Actions
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="d in deliveries"
                        :key="d.id"
                        class="border-border hover:bg-muted/50 border-t"
                    >
                        <td class="text-foreground p-4 font-mono">
                            #{{ d.id }}
                        </td>
                        <td class="text-muted-foreground p-4">
                            {{ d.consumer_name }}
                        </td>
                        <td class="text-muted-foreground p-4">{{ d.event }}</td>
                        <td class="p-4">
                            <Badge
                                variant="outline"
                                :class="statusClass(d.status)"
                                >{{ d.status }}</Badge
                            >
                        </td>
                        <td class="text-muted-foreground p-4">
                            {{ d.attempts }}
                        </td>
                        <td
                            class="text-muted-foreground max-w-64 truncate p-4 text-xs"
                        >
                            {{ d.last_error ?? '—' }}
                        </td>
                        <td class="p-4 text-right">
                            <Button
                                size="sm"
                                variant="outline"
                                @click="replay(d.id)"
                                >Replay</Button
                            >
                        </td>
                    </tr>
                    <tr v-if="deliveries.length === 0">
                        <td
                            colspan="7"
                            class="text-muted-foreground p-4 text-center"
                        >
                            No deliveries yet.
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <Dialog :open="showModal" @update:open="showModal = $event">
            <DialogContent class="max-w-lg">
                <DialogHeader
                    ><DialogTitle>New API Consumer</DialogTitle></DialogHeader
                >
                <form @submit.prevent="submit" class="space-y-4">
                    <div class="grid gap-2">
                        <Label>Name</Label
                        ><Input
                            v-model="form.name"
                            required
                            placeholder="OTA Partner"
                        />
                    </div>
                    <div class="grid gap-2">
                        <Label
                            >Single property (leave empty for
                            multi-property)</Label
                        >
                        <Select v-model="form.branch_id"
                            ><SelectTrigger
                                ><SelectValue
                                    placeholder="Global (multi-property)"
                            /></SelectTrigger>
                            <SelectContent
                                ><SelectItem
                                    v-for="b in branches"
                                    :key="b.id"
                                    :value="String(b.id)"
                                    >{{ b.name }}</SelectItem
                                ></SelectContent
                            ></Select
                        >
                    </div>
                    <div v-if="form.branch_id === ''" class="grid gap-2">
                        <Label>Properties (multi-property)</Label>
                        <div class="flex flex-wrap gap-2">
                            <label
                                v-for="b in branches"
                                :key="b.id"
                                class="flex items-center gap-1 text-sm"
                                ><input
                                    type="checkbox"
                                    :value="String(b.id)"
                                    @change="toggleBranch(String(b.id))"
                                />
                                {{ b.name }}</label
                            >
                        </div>
                    </div>
                    <div class="grid gap-2">
                        <Label>Scopes</Label>
                        <div class="flex flex-wrap gap-2">
                            <label
                                v-for="s in scopes"
                                :key="s"
                                class="flex items-center gap-1 text-sm"
                                ><input
                                    type="checkbox"
                                    :value="s"
                                    @change="toggleScope(s)"
                                />
                                {{ s }}</label
                            >
                        </div>
                    </div>
                    <div class="grid gap-2">
                        <Label>Webhook URL (optional)</Label
                        ><Input
                            v-model="form.webhook_url"
                            type="url"
                            placeholder="https://partner.example/hooks/pms"
                        />
                    </div>
                    <DialogFooter
                        ><Button type="submit"
                            >Create & Issue Token</Button
                        ></DialogFooter
                    >
                </form>
            </DialogContent>
        </Dialog>

        <!-- Dialog: 1-Click Website Reservation Integration -->
        <Dialog v-model:open="showWebsiteModal">
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Website Reservation Integration</DialogTitle>
                </DialogHeader>
                <form
                    class="grid gap-4"
                    @submit.prevent="submitWebsiteIntegration"
                >
                    <p class="text-muted-foreground text-sm">
                        Automatically provisions a scoped API consumer and token
                        with <code>availability.view</code>,
                        <code>rate_plans.view</code>,
                        <code>reservations.create</code>,
                        <code>reservations.view</code>, and
                        <code>reservations.cancel</code>.
                    </p>
                    <div class="grid gap-2">
                        <Label for="website-branch">Property / Branch</Label>
                        <select
                            id="website-branch"
                            v-model="websiteForm.branch_id"
                            class="border-input bg-background text-foreground rounded-md border px-3 py-2 text-sm"
                            required
                        >
                            <option
                                v-for="b in branches"
                                :key="b.id"
                                :value="String(b.id)"
                            >
                                {{ b.name }}
                            </option>
                        </select>
                    </div>
                    <div class="grid gap-2">
                        <Label for="website-name">Website Name (optional)</Label>
                        <Input
                            id="website-name"
                            v-model="websiteForm.website_name"
                            placeholder="Hotel Booking Website"
                        />
                    </div>
                    <div class="grid gap-2">
                        <Label for="website-webhook"
                            >Reservation Webhook URL (optional)</Label
                        >
                        <Input
                            id="website-webhook"
                            v-model="websiteForm.webhook_url"
                            type="url"
                            placeholder="https://hotel-website.com/api/pms-webhook"
                        />
                    </div>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            @click="showWebsiteModal = false"
                        >
                            Cancel
                        </Button>
                        <Button
                            type="submit"
                            :disabled="
                                websiteForm.processing ||
                                !websiteForm.branch_id
                            "
                        >
                            Provision Website Integration
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>

        <!-- Dialog: Website Integration Kit -->
        <Dialog v-model:open="showKitModal">
            <DialogContent class="max-h-[85vh] max-w-2xl overflow-y-auto">
                <DialogHeader>
                    <DialogTitle>
                        Website Integration Kit ·
                        {{ websiteIntegrationKit?.branch_name }}
                    </DialogTitle>
                </DialogHeader>
                <div v-if="websiteIntegrationKit" class="space-y-4 text-sm">
                    <p class="text-muted-foreground">
                        Share these credentials with your website developer or
                        paste the snippet into your booking engine. The Bearer
                        token is shown once.
                    </p>

                    <div class="grid gap-3 sm:grid-cols-2">
                        <div class="rounded-lg border p-3">
                            <p class="text-muted-foreground text-xs">
                                API Base URL
                            </p>
                            <p class="mt-1 font-mono text-xs break-all">
                                {{ websiteIntegrationKit.base_url }}
                            </p>
                        </div>
                        <div class="rounded-lg border p-3">
                            <p class="text-muted-foreground text-xs">
                                X-Branch-Id Header
                            </p>
                            <p class="mt-1 font-mono text-xs tabular-nums">
                                {{ websiteIntegrationKit.branch_id }}
                            </p>
                        </div>
                    </div>

                    <div class="rounded-lg border p-3">
                        <div class="flex items-center justify-between">
                            <p class="text-muted-foreground text-xs">
                                Bearer Token
                            </p>
                            <Button
                                size="sm"
                                variant="ghost"
                                class="h-6 px-2 text-xs"
                                @click="
                                    copyKitValue(
                                        'token',
                                        websiteIntegrationKit.token,
                                    )
                                "
                            >
                                <Check
                                    v-if="copiedField === 'token'"
                                    class="mr-1 h-3 w-3 text-emerald-500"
                                />
                                <Copy v-else class="mr-1 h-3 w-3" />
                                {{
                                    copiedField === 'token' ? 'Copied' : 'Copy'
                                }}
                            </Button>
                        </div>
                        <p class="mt-1 font-mono text-xs break-all">
                            {{ websiteIntegrationKit.token }}
                        </p>
                    </div>

                    <div
                        v-if="websiteIntegrationKit.webhook_secret"
                        class="rounded-lg border p-3"
                    >
                        <p class="text-muted-foreground text-xs">
                            Webhook Signing Secret
                        </p>
                        <p class="mt-1 font-mono text-xs break-all">
                            {{ websiteIntegrationKit.webhook_secret }}
                        </p>
                    </div>

                    <div class="space-y-1.5">
                        <div class="flex items-center justify-between">
                            <p class="text-xs font-semibold uppercase">
                                Website Integration Snippet (JS)
                            </p>
                            <Button
                                size="sm"
                                variant="ghost"
                                class="h-6 px-2 text-xs"
                                @click="
                                    copyKitValue('snippet', websiteFetchSnippet)
                                "
                            >
                                <Check
                                    v-if="copiedField === 'snippet'"
                                    class="mr-1 h-3 w-3 text-emerald-500"
                                />
                                <Copy v-else class="mr-1 h-3 w-3" />
                                {{
                                    copiedField === 'snippet'
                                        ? 'Copied'
                                        : 'Copy'
                                }}
                            </Button>
                        </div>
                        <pre
                            class="bg-muted/40 overflow-x-auto rounded-lg border p-3 font-mono text-xs leading-relaxed"
                        ><code>{{ websiteFetchSnippet }}</code></pre>
                    </div>
                </div>
                <DialogFooter>
                    <Button @click="showKitModal = false">Done</Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </div>
</template>
