import { createInertiaApp } from '@inertiajs/vue3';
import '@vuepic/vue-datepicker/dist/main.css';
import { initializeTheme } from '@/composables/useAppearance';
import AppLayout from '@/layouts/AppLayout.vue';
import AuthLayout from '@/layouts/AuthLayout.vue';
import MarketingLayout from '@/layouts/marketing/MarketingLayout.vue';
import SettingsLayout from '@/layouts/settings/Layout.vue';
import { initializeFlashToast } from '@/lib/flashToast';
import { initIdempotencyHeader } from '@/lib/idempotency';

const appName = 'HospitalityOS';

void createInertiaApp({
    title: (title) => {
        const base = title || appName;

        if (
            base === appName ||
            base.toLowerCase().includes(appName.toLowerCase())
        ) {
            return base;
        }

        return `${base} - ${appName}`;
    },
    layout: (name) => {
        switch (true) {
            case name === 'Welcome':
            case name.startsWith('booking/'):
            case name.startsWith('guest/'):
            case name?.startsWith('errors/'):
                return null;
            case name.startsWith('marketing/'):
                return MarketingLayout;
            case name.startsWith('auth/'):
                return AuthLayout;
            case name.startsWith('settings/') ||
                name === 'settings/YieldRules' ||
                name === 'settings/RateOverrides':
                return [AppLayout, SettingsLayout];
            default:
                return AppLayout;
        }
    },
    progress: {
        color: '#4B5563',
    },
});

// This will set light / dark mode on page load...
initializeTheme();

// This will listen for flash toast data from the server...
initializeFlashToast();

// Attach X-Idempotency-Key to every mutating Inertia visit...
initIdempotencyHeader();

// Initialize WebSocket listener...
import { initEcho } from '@/bootstrap';
import { configureEcho } from '@laravel/echo-vue';

configureEcho({
    broadcaster: 'pusher',
});

if (typeof window !== 'undefined') {
    window.initEcho = initEcho;

    // Offline support pulls in WatermelonDB; defer it so it stays out of the
    // entry chunk (it is only needed once the shell has painted).
    void import('@/lib/offlineSync').then(
        ({
            initOfflineSync,
            registerOfflinePurgeHooks,
            registerOfflineWorker,
        }) => {
            void registerOfflineWorker();
            initOfflineSync();
            registerOfflinePurgeHooks();
        },
    );
}
