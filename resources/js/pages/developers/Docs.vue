<script setup lang="ts">
import { computed, ref } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import {
    BookOpen,
    Check,
    ChevronDown,
    ChevronRight,
    Copy,
    KeyRound,
    Search,
} from '@lucide/vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import ChartCard from '@/components/analytics/ChartCard.vue';

interface SpecParameter {
    name: string;
    in: string;
    required?: boolean;
    description?: string;
    schema?: { type?: string; format?: string };
}

interface SpecOperation {
    summary?: string;
    operationId?: string;
    parameters?: SpecParameter[];
    responses?: Record<string, { description?: string }>;
    'x-abilities'?: string[];
    abilities?: string[];
}

interface OpenApiSpec {
    openapi?: string;
    info?: { title?: string; version?: string; description?: string };
    paths?: Record<string, Record<string, SpecOperation>>;
}

interface EndpointEntry {
    id: string;
    method: string;
    path: string;
    summary: string;
    abilities: string[];
    parameters: SpecParameter[];
    responses: Array<{ code: string; description: string }>;
}

const props = defineProps<{
    spec: OpenApiSpec;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: '/dashboard' },
            { title: 'Developers', href: '/developers' },
            { title: 'API Docs', href: '#' },
        ],
    },
});

const searchQuery = ref('');
const selectedMethod = ref<string>('ALL');
const expandedIds = ref<Set<string>>(new Set());
const copiedId = ref<string | null>(null);

const endpoints = computed<EndpointEntry[]>(() => {
    const result: EndpointEntry[] = [];
    const paths = props.spec?.paths ?? {};

    for (const [path, methods] of Object.entries(paths)) {
        for (const [method, op] of Object.entries(methods)) {
            if (!op || typeof op !== 'object') {
                continue;
            }
            const upperMethod = method.toUpperCase();
            const abilities = op['x-abilities'] ?? op.abilities ?? [];
            const responses = Object.entries(op.responses ?? {}).map(
                ([code, info]) => ({
                    code,
                    description: info?.description ?? '',
                }),
            );

            result.push({
                id: `${upperMethod}:${path}`,
                method: upperMethod,
                path,
                summary: op.summary ?? '',
                abilities,
                parameters: op.parameters ?? [],
                responses,
            });
        }
    }

    return result;
});

const filteredEndpoints = computed(() => {
    const q = searchQuery.value.trim().toLowerCase();
    return endpoints.value.filter((ep) => {
        if (
            selectedMethod.value !== 'ALL' &&
            ep.method !== selectedMethod.value
        ) {
            return false;
        }
        if (!q) {
            return true;
        }
        return (
            ep.path.toLowerCase().includes(q) ||
            ep.summary.toLowerCase().includes(q) ||
            ep.abilities.some((a) => a.toLowerCase().includes(q))
        );
    });
});

function toggleEndpoint(id: string): void {
    const next = new Set(expandedIds.value);
    if (next.has(id)) {
        next.delete(id);
    } else {
        next.add(id);
    }
    expandedIds.value = next;
}

function methodBadgeClass(method: string): string {
    if (method === 'GET') {
        return 'border-emerald-500/30 bg-emerald-500/10 text-emerald-600 dark:text-emerald-400';
    }
    if (method === 'POST') {
        return 'border-indigo-500/30 bg-indigo-500/10 text-indigo-600 dark:text-indigo-400';
    }
    if (method === 'PUT' || method === 'PATCH') {
        return 'border-amber-500/30 bg-amber-500/10 text-amber-600 dark:text-amber-400';
    }
    if (method === 'DELETE') {
        return 'border-rose-500/30 bg-rose-500/10 text-rose-600 dark:text-rose-400';
    }
    return 'border-border bg-muted text-muted-foreground';
}

function buildCurlSnippet(ep: EndpointEntry): string {
    const origin =
        typeof window !== 'undefined'
            ? window.location.origin
            : 'https://your-hotel-domain.test';
    const queryParams = ep.parameters
        .filter((p) => p.in === 'query' && p.required)
        .map((p) => `${p.name}=<value>`)
        .join('&');
    const url = queryParams
        ? `${origin}${ep.path}?${queryParams}`
        : `${origin}${ep.path}`;

    const headers = [
        `-H "Authorization: Bearer <YOUR_API_TOKEN>"`,
        `-H "Accept: application/json"`,
    ];

    for (const param of ep.parameters.filter((p) => p.in === 'header')) {
        headers.push(`-H "${param.name}: <value>"`);
    }

    if (ep.method === 'POST' || ep.method === 'PUT') {
        headers.push(`-H "Content-Type: application/json"`);
        return `curl -X ${ep.method} "${url}" \\\n  ${headers.join(' \\\n  ')} \\\n  -d '{}'`;
    }

    return `curl -X ${ep.method} "${url}" \\\n  ${headers.join(' \\\n  ')}`;
}

async function copyText(id: string, text: string): Promise<void> {
    if (typeof navigator !== 'undefined' && navigator.clipboard) {
        await navigator.clipboard.writeText(text);
        copiedId.value = id;
        setTimeout(() => {
            if (copiedId.value === id) {
                copiedId.value = null;
            }
        }, 1800);
    }
}
</script>

<template>
    <Head title="API Documentation" />

    <div class="flex h-full flex-1 flex-col gap-6 p-4 md:p-6">
        <header
            class="border-border/60 flex flex-col justify-between gap-4 border-b pb-4 sm:flex-row sm:items-center"
        >
            <div class="space-y-1">
                <div class="flex flex-wrap items-center gap-2.5">
                    <h1
                        class="text-foreground text-2xl font-bold tracking-tight"
                    >
                        {{ spec.info?.title ?? 'API Documentation' }}
                    </h1>
                    <Badge variant="outline" class="tabular-nums">
                        OpenAPI {{ spec.openapi ?? '3.1' }} · v{{
                            spec.info?.version ?? '1.0'
                        }}
                    </Badge>
                </div>
                <p class="text-muted-foreground text-sm">
                    {{
                        spec.info?.description ??
                        'Versioned REST endpoints for website booking engines, channel partners, and analytics.'
                    }}
                </p>
            </div>

            <Link
                href="/developers"
                class="border-border/60 bg-card/95 hover:bg-muted/70 text-foreground inline-flex items-center gap-1.5 self-start rounded-lg border px-3 py-1.5 text-xs font-medium transition-colors sm:self-auto"
            >
                <KeyRound class="h-3.5 w-3.5" />
                <span>API Keys &amp; Website Setup</span>
            </Link>
        </header>

        <!-- Search & Method Filter -->
        <div
            class="flex flex-col justify-between gap-3 sm:flex-row sm:items-center"
        >
            <div class="relative w-full sm:max-w-sm">
                <Search
                    class="text-muted-foreground pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2"
                />
                <Input
                    v-model="searchQuery"
                    placeholder="Filter by path, summary, or ability…"
                    class="pl-9"
                />
            </div>

            <div class="flex flex-wrap items-center gap-1.5">
                <Button
                    v-for="method in ['ALL', 'GET', 'POST', 'PUT', 'DELETE']"
                    :key="method"
                    size="sm"
                    :variant="selectedMethod === method ? 'default' : 'outline'"
                    class="h-8 px-3 text-xs"
                    @click="selectedMethod = method"
                >
                    {{ method }}
                </Button>
            </div>
        </div>

        <!-- Endpoints List -->
        <ChartCard
            title="Endpoints"
            :subtitle="`${filteredEndpoints.length} of ${endpoints.length} endpoint(s) shown`"
        >
            <div
                v-if="filteredEndpoints.length === 0"
                class="text-muted-foreground flex items-center gap-2 py-8 text-sm"
            >
                <BookOpen class="h-4 w-4" />
                <span>No API endpoints match your current filter.</span>
            </div>

            <div v-else class="divide-border/60 divide-y">
                <div
                    v-for="ep in filteredEndpoints"
                    :key="ep.id"
                    class="py-3 first:pt-1 last:pb-1"
                >
                    <button
                        type="button"
                        class="hover:bg-muted/40 flex w-full flex-col justify-between gap-2 rounded-lg p-2 text-left transition-colors sm:flex-row sm:items-center"
                        @click="toggleEndpoint(ep.id)"
                    >
                        <div class="flex min-w-0 items-center gap-2.5">
                            <component
                                :is="
                                    expandedIds.has(ep.id)
                                        ? ChevronDown
                                        : ChevronRight
                                "
                                class="text-muted-foreground h-4 w-4 shrink-0"
                            />
                            <span
                                :class="methodBadgeClass(ep.method)"
                                class="inline-flex w-16 shrink-0 items-center justify-center rounded-md border px-2 py-0.5 text-xs font-semibold tabular-nums"
                            >
                                {{ ep.method }}
                            </span>
                            <code
                                class="text-foreground truncate text-sm font-medium"
                            >
                                {{ ep.path }}
                            </code>
                        </div>

                        <div
                            class="flex flex-wrap items-center gap-2 pl-6 sm:pl-0"
                        >
                            <span class="text-muted-foreground text-xs">
                                {{ ep.summary }}
                            </span>
                        </div>
                    </button>

                    <div
                        v-if="expandedIds.has(ep.id)"
                        class="border-border/50 bg-muted/20 mt-2 ml-2 space-y-4 rounded-xl border p-4 sm:ml-6"
                    >
                        <div
                            v-if="ep.abilities.length > 0"
                            class="flex flex-wrap items-center gap-2 text-xs"
                        >
                            <span class="text-muted-foreground font-medium"
                                >Required scopes:</span
                            >
                            <Badge
                                v-for="ability in ep.abilities"
                                :key="ability"
                                variant="secondary"
                                class="font-mono text-[11px]"
                            >
                                {{ ability }}
                            </Badge>
                        </div>

                        <div v-if="ep.parameters.length > 0" class="space-y-2">
                            <p
                                class="text-foreground text-xs font-semibold uppercase"
                            >
                                Parameters
                            </p>
                            <div class="overflow-x-auto">
                                <table class="w-full text-left text-xs">
                                    <thead
                                        class="text-muted-foreground border-b"
                                    >
                                        <tr>
                                            <th class="py-1.5 pr-3 font-medium">
                                                Name
                                            </th>
                                            <th class="py-1.5 pr-3 font-medium">
                                                In
                                            </th>
                                            <th class="py-1.5 pr-3 font-medium">
                                                Required
                                            </th>
                                            <th class="py-1.5 font-medium">
                                                Description
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-border/50 divide-y">
                                        <tr
                                            v-for="param in ep.parameters"
                                            :key="`${param.in}-${param.name}`"
                                        >
                                            <td
                                                class="py-1.5 pr-3 font-mono font-medium"
                                            >
                                                {{ param.name }}
                                            </td>
                                            <td
                                                class="text-muted-foreground py-1.5 pr-3"
                                            >
                                                {{ param.in }}
                                            </td>
                                            <td class="py-1.5 pr-3">
                                                <span
                                                    v-if="param.required"
                                                    class="text-rose-600 dark:text-rose-400"
                                                    >yes</span
                                                >
                                                <span
                                                    v-else
                                                    class="text-muted-foreground"
                                                    >no</span
                                                >
                                            </td>
                                            <td
                                                class="text-muted-foreground py-1.5"
                                            >
                                                {{
                                                    param.description ??
                                                    param.schema?.type ??
                                                    '—'
                                                }}
                                            </td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <div class="space-y-1.5">
                            <div class="flex items-center justify-between">
                                <p
                                    class="text-foreground text-xs font-semibold uppercase"
                                >
                                    Example cURL
                                </p>
                                <Button
                                    size="sm"
                                    variant="ghost"
                                    class="h-7 px-2 text-xs"
                                    @click="
                                        copyText(ep.id, buildCurlSnippet(ep))
                                    "
                                >
                                    <Check
                                        v-if="copiedId === ep.id"
                                        class="mr-1 h-3.5 w-3.5 text-emerald-500"
                                    />
                                    <Copy v-else class="mr-1 h-3.5 w-3.5" />
                                    <span>{{
                                        copiedId === ep.id ? 'Copied' : 'Copy'
                                    }}</span>
                                </Button>
                            </div>
                            <pre
                                class="bg-background/90 border-border/60 overflow-x-auto rounded-lg border p-3 font-mono text-xs leading-relaxed"
                            ><code>{{ buildCurlSnippet(ep) }}</code></pre>
                        </div>

                        <div
                            v-if="ep.responses.length > 0"
                            class="flex flex-wrap gap-2 text-xs"
                        >
                            <span
                                v-for="res in ep.responses"
                                :key="res.code"
                                class="border-border/60 bg-background/70 rounded-md border px-2 py-1"
                            >
                                <span class="font-mono font-semibold">{{
                                    res.code
                                }}</span>
                                <span class="text-muted-foreground">
                                    · {{ res.description }}</span
                                >
                            </span>
                        </div>
                    </div>
                </div>
            </div>
        </ChartCard>
    </div>
</template>
