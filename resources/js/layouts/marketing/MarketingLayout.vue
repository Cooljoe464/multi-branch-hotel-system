<script setup lang="ts">
import { computed, onMounted, watch } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import MarketingNav from '@/components/marketing/MarketingNav.vue';
import MarketingFooter from '@/components/marketing/MarketingFooter.vue';
import ConsentBanner from '@/components/marketing/ConsentBanner.vue';
import { initAnalytics, trackPageView } from '@/lib/analytics';

const page = usePage();

const marketing = computed(
    () => page.props.marketing as Record<string, any> | undefined,
);

onMounted(() => {
    initAnalytics(marketing.value?.ga4_measurement_id);
    trackPageView(page.url);
});

watch(
    () => page.url,
    (url) => trackPageView(url),
);
</script>

<template>
    <div class="marketing-root flex min-h-screen flex-col">
        <Link href="#main" class="marketing-skip">Skip to content</Link>
        <MarketingNav />
        <main id="main" class="flex-1">
            <slot />
        </main>
        <MarketingFooter />
        <ConsentBanner
            :measurement-id="marketing?.ga4_measurement_id ?? null"
        />
    </div>
</template>
