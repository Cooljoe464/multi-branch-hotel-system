<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { Search } from '@lucide/vue';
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

type SeoSettings = {
    seo_title: string | null;
    seo_description: string | null;
    seo_keywords: string | null;
    seo_robots: string;
    google_site_verification: string | null;
};

const props = defineProps<{
    settings: SeoSettings;
    robotsOptions: Array<{ value: string; label: string }>;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: '/dashboard' },
            { title: 'SEO settings', href: '/settings/seo' },
        ],
    },
});

const form = useForm({
    seo_title: props.settings.seo_title ?? '',
    seo_description: props.settings.seo_description ?? '',
    seo_keywords: props.settings.seo_keywords ?? '',
    seo_robots: props.settings.seo_robots || 'index,follow',
    google_site_verification: props.settings.google_site_verification ?? '',
});

function submit(): void {
    form.put('/settings/seo', { preserveScroll: true });
}
</script>

<template>
    <Head title="SEO settings" />

    <div class="space-y-6">
        <Heading
            variant="small"
            title="SEO & metadata"
            description="Control how the public marketing site appears in search results and social previews."
        />

        <form class="space-y-8" @submit.prevent="submit">
            <section class="space-y-4">
                <div class="flex items-center gap-2">
                    <Search class="text-muted-foreground size-4" />
                    <h2 class="text-sm font-semibold">Search appearance</h2>
                </div>

                <div class="grid gap-2">
                    <Label for="seo_title">Site title</Label>
                    <Input
                        id="seo_title"
                        v-model="form.seo_title"
                        maxlength="70"
                        placeholder="HospitalityOS"
                    />
                    <p class="text-muted-foreground text-xs">
                        Appended to page titles that do not already include it.
                        Keep it under 70 characters.
                    </p>
                </div>

                <div class="grid gap-2">
                    <Label for="seo_description">Meta description</Label>
                    <textarea
                        id="seo_description"
                        v-model="form.seo_description"
                        rows="3"
                        maxlength="320"
                        class="border-input bg-background text-foreground focus-visible:ring-ring w-full rounded-md border px-3 py-2 text-sm shadow-xs outline-none focus-visible:ring-[3px]"
                        placeholder="The operating system for multi-property hotels."
                    />
                    <p class="text-muted-foreground text-xs">
                        Used as the default description on pages without their
                        own metadata. {{ form.seo_description.length }}/320
                    </p>
                </div>

                <div class="grid gap-6 sm:grid-cols-2">
                    <div class="grid gap-2">
                        <Label for="seo_keywords">Keywords</Label>
                        <Input
                            id="seo_keywords"
                            v-model="form.seo_keywords"
                            placeholder="hotel software, PMS, channel manager"
                        />
                        <p class="text-muted-foreground text-xs">
                            Comma-separated. Minor ranking signal, but useful
                            for niche terms.
                        </p>
                    </div>

                    <div class="grid gap-2">
                        <Label>Search engine visibility</Label>
                        <Select v-model="form.seo_robots">
                            <SelectTrigger class="w-full">
                                <SelectValue placeholder="Select visibility" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem
                                    v-for="option in props.robotsOptions"
                                    :key="option.value"
                                    :value="option.value"
                                >
                                    {{ option.label }}
                                </SelectItem>
                            </SelectContent>
                        </Select>
                    </div>
                </div>
            </section>

            <section class="space-y-4">
                <h2 class="text-sm font-semibold">Verification</h2>

                <div class="grid gap-2">
                    <Label for="google_site_verification">
                        Google Search Console verification code
                    </Label>
                    <Input
                        id="google_site_verification"
                        v-model="form.google_site_verification"
                        placeholder="google-site-verification=..."
                    />
                    <p class="text-muted-foreground text-xs">
                        Paste the value from the HTML tag method in Search
                        Console. It is emitted as a meta tag on the public site.
                    </p>
                </div>
            </section>

            <div class="flex items-center gap-4">
                <Button type="submit" :disabled="form.processing">
                    Save SEO settings
                </Button>
            </div>
        </form>
    </div>
</template>
