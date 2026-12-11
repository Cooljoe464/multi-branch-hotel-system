<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { ExternalLink, Plus, Trash2 } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import Heading from '@/components/Heading.vue';

type SitemapEntry = {
    route: string;
    label: string;
    enabled: boolean;
    priority: string;
    changefreq: string;
};

type ExtraUrl = {
    url: string;
    priority: string;
    changefreq: string;
};

const props = defineProps<{
    settings: {
        is_enabled: boolean;
        entries: SitemapEntry[];
        extra_urls: ExtraUrl[];
    };
    changefreqs: string[];
    sitemapUrl: string;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: '/dashboard' },
            { title: 'Sitemap', href: '/settings/sitemap' },
        ],
    },
});

const form = useForm({
    is_enabled: props.settings.is_enabled,
    entries: props.settings.entries.map((entry) => ({ ...entry })),
    extra_urls: props.settings.extra_urls.map((url) => ({ ...url })),
});

function addUrl(): void {
    form.extra_urls.push({
        url: '',
        priority: '0.5',
        changefreq: 'monthly',
    });
}

function removeUrl(index: number): void {
    form.extra_urls.splice(index, 1);
}

function submit(): void {
    form.transform((data) => ({
        is_enabled: data.is_enabled,
        entries: Object.fromEntries(
            data.entries.map((entry) => [
                entry.route,
                {
                    enabled: entry.enabled,
                    priority: String(entry.priority),
                    changefreq: entry.changefreq,
                },
            ]),
        ),
        extra_urls: data.extra_urls
            .filter((entry) => entry.url.trim() !== '')
            .map((entry) => ({
                url: entry.url.trim(),
                priority: String(entry.priority),
                changefreq: entry.changefreq,
            })),
    }));

    form.put('/settings/sitemap', { preserveScroll: true });
}
</script>

<template>
    <Head title="Sitemap settings" />

    <div class="space-y-6">
        <Heading
            variant="small"
            title="Sitemap configuration"
            description="Choose which public pages search engines can discover and how they are prioritised."
        />

        <form class="space-y-8" @submit.prevent="submit">
            <section class="border-border space-y-4 rounded-lg border p-4">
                <label class="flex items-center gap-2 text-sm font-medium">
                    <input v-model="form.is_enabled" type="checkbox" />
                    Publish the sitemap
                </label>
                <p class="text-muted-foreground text-xs">
                    When disabled, <code>/sitemap.xml</code> returns 404 and
                    robots.txt stops advertising it.
                </p>
                <a
                    :href="props.sitemapUrl"
                    target="_blank"
                    rel="noopener"
                    class="text-primary inline-flex items-center gap-1 text-sm hover:underline"
                >
                    View current sitemap
                    <ExternalLink class="size-3.5" />
                </a>
            </section>

            <section class="space-y-3">
                <div>
                    <h2 class="text-sm font-semibold">Pages</h2>
                    <p class="text-muted-foreground text-sm">
                        Disabled pages are omitted from the sitemap.
                    </p>
                </div>

                <div
                    class="border-border divide-border divide-y rounded-lg border"
                >
                    <div
                        v-for="entry in form.entries"
                        :key="entry.route"
                        class="flex flex-wrap items-center gap-3 p-3"
                    >
                        <label
                            class="flex min-w-48 flex-1 items-center gap-2 text-sm"
                        >
                            <input v-model="entry.enabled" type="checkbox" />
                            {{ entry.label }}
                        </label>

                        <div class="flex items-center gap-2">
                            <Label class="text-muted-foreground text-xs">
                                Priority
                            </Label>
                            <Input
                                v-model="entry.priority"
                                type="number"
                                min="0"
                                max="1"
                                step="0.1"
                                class="w-20"
                            />
                        </div>

                        <div class="flex items-center gap-2">
                            <Label class="text-muted-foreground text-xs">
                                Frequency
                            </Label>
                            <Select v-model="entry.changefreq">
                                <SelectTrigger class="w-36">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem
                                        v-for="frequency in props.changefreqs"
                                        :key="frequency"
                                        :value="frequency"
                                    >
                                        {{ frequency }}
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                        </div>
                    </div>
                </div>
            </section>

            <section class="space-y-3">
                <div class="flex items-center justify-between">
                    <div>
                        <h2 class="text-sm font-semibold">Additional URLs</h2>
                        <p class="text-muted-foreground text-sm">
                            Add public pages that are not part of the built-in
                            list.
                        </p>
                    </div>
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        @click="addUrl"
                    >
                        <Plus class="mr-1 size-4" /> Add URL
                    </Button>
                </div>

                <div
                    v-if="form.extra_urls.length === 0"
                    class="border-border text-muted-foreground rounded-lg border border-dashed p-4 text-sm"
                >
                    No additional URLs configured.
                </div>

                <div
                    v-for="(entry, index) in form.extra_urls"
                    :key="index"
                    class="border-border flex flex-wrap items-center gap-2 rounded-lg border p-3"
                >
                    <Input
                        v-model="entry.url"
                        placeholder="https://example.com/page"
                        class="min-w-64 flex-1"
                    />
                    <Input
                        v-model="entry.priority"
                        type="number"
                        min="0"
                        max="1"
                        step="0.1"
                        class="w-20"
                    />
                    <Select v-model="entry.changefreq">
                        <SelectTrigger class="w-36">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem
                                v-for="frequency in props.changefreqs"
                                :key="frequency"
                                :value="frequency"
                            >
                                {{ frequency }}
                            </SelectItem>
                        </SelectContent>
                    </Select>
                    <Button
                        type="button"
                        variant="ghost"
                        size="sm"
                        @click="removeUrl(index)"
                    >
                        <Trash2 class="size-4" />
                    </Button>
                </div>
            </section>

            <div class="flex items-center gap-4">
                <Button type="submit" :disabled="form.processing">
                    Save sitemap settings
                </Button>
            </div>
        </form>
    </div>
</template>
