<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref } from 'vue';
import { Link } from '@inertiajs/vue3';
import { getConsent, initAnalytics, setConsent } from '@/lib/analytics';
import { privacy } from '@/routes/marketing/legal';

const props = defineProps<{
    measurementId?: string | null;
}>();

const visible = ref(false);

function decide(choice: 'granted' | 'denied') {
    setConsent(choice);
    visible.value = false;
}

function open() {
    visible.value = true;
}

onMounted(() => {
    initAnalytics(props.measurementId);
    visible.value = Boolean(props.measurementId) && getConsent() === null;

    window.addEventListener('open-consent', open);
});

onBeforeUnmount(() => {
    window.removeEventListener('open-consent', open);
});
</script>

<template>
    <div
        v-if="visible"
        class="fixed inset-x-4 bottom-4 z-50 mx-auto max-w-2xl"
        role="dialog"
        aria-live="polite"
        aria-label="Analytics consent"
    >
        <div
            class="border-line bg-surface rounded-xl border p-5 shadow-[0_24px_60px_-30px_rgba(15,26,23,0.5)] sm:p-6"
        >
            <p class="text-ink text-sm font-medium">A note on analytics</p>
            <p class="text-ink-soft mt-1.5 text-sm leading-relaxed">
                We use Google Analytics to understand which pages help hotel
                teams. Nothing loads until you choose. You can change this any
                time from the footer.
                <Link
                    :href="privacy()"
                    class="text-palm underline underline-offset-2"
                >
                    Privacy policy
                </Link>
            </p>
            <div class="mt-4 flex flex-wrap gap-2">
                <button
                    type="button"
                    class="bg-ink text-canvas hover:bg-palm focus-visible:ring-brass rounded-full px-4 py-2 text-sm font-medium transition focus-visible:ring-2 focus-visible:outline-none"
                    @click="decide('granted')"
                >
                    Accept analytics
                </button>
                <button
                    type="button"
                    class="border-line text-ink hover:border-ink/30 focus-visible:ring-brass rounded-full border px-4 py-2 text-sm font-medium transition focus-visible:ring-2 focus-visible:outline-none"
                    @click="decide('denied')"
                >
                    Essential only
                </button>
            </div>
        </div>
    </div>
</template>
