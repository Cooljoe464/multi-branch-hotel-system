<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import type { MarketingSeo } from '@/types/marketing';

const props = defineProps<{ seo: MarketingSeo }>();
</script>

<template>
    <Head>
        <title>{{ props.seo.title }}</title>
        <meta name="description" :content="props.seo.description" />
        <meta
            v-if="props.seo.keywords"
            name="keywords"
            :content="props.seo.keywords"
        />
        <meta
            v-if="props.seo.robots"
            name="robots"
            :content="props.seo.robots"
        />
        <meta
            v-if="props.seo.verification"
            name="google-site-verification"
            :content="props.seo.verification"
        />
        <link rel="canonical" :href="props.seo.canonical" />
        <meta property="og:type" :content="props.seo.type ?? 'website'" />
        <meta property="og:title" :content="props.seo.title" />
        <meta property="og:description" :content="props.seo.description" />
        <meta property="og:url" :content="props.seo.canonical" />
        <meta property="og:image" :content="props.seo.image" />
        <meta property="og:site_name" content="HospitalityOS" />
        <meta name="twitter:card" content="summary_large_image" />
        <meta name="twitter:title" :content="props.seo.title" />
        <meta name="twitter:description" :content="props.seo.description" />
        <meta name="twitter:image" :content="props.seo.image" />
        <component
            :is="'script'"
            v-if="props.seo.json_ld"
            type="application/ld+json"
            v-html="JSON.stringify(props.seo.json_ld)"
        />
    </Head>
</template>
