import { onMounted, onUnmounted, ref, watch, type Ref } from 'vue';
import { router } from '@inertiajs/vue3';
import { initEcho } from '@/bootstrap';

const RELOAD_ONLY = [
    'chartData',
    'unassignedReservations',
    'availability',
    'reservations',
    'rooms',
] as const;
const RELOAD_COALESCE_MS = 600;
const POLL_INTERVAL_MS = 60_000;

type RealtimeState = 'idle' | 'connecting' | 'connected' | 'disconnected';

type RealtimeChannel = {
    listen: (event: string, callback: () => void) => unknown;
    leave: () => void;
};

export function useTapeChartRealtime(branchId: Ref<number | null>) {
    const connectionState = ref<RealtimeState>('idle');

    let echoInstance: ReturnType<typeof initEcho> | null = null;
    let channel: RealtimeChannel | null = null;
    let pollTimer: ReturnType<typeof setInterval> | null = null;
    let coalesceTimer: ReturnType<typeof setTimeout> | null = null;
    let isMounted = false;

    const reloadData = (): void => {
        router.reload({
            only: [...RELOAD_ONLY],
        });
    };

    /**
     * Broadcasts arrive in bursts (a single night audit can emit dozens of
     * room status changes). Collapse them into one partial reload so the grid
     * does not refetch its full payload once per event.
     */
    const scheduleReload = (): void => {
        if (coalesceTimer !== null) {
            return;
        }

        coalesceTimer = setTimeout(() => {
            coalesceTimer = null;
            reloadData();
        }, RELOAD_COALESCE_MS);
    };

    const stopCoalescing = (): void => {
        if (coalesceTimer !== null) {
            clearTimeout(coalesceTimer);
            coalesceTimer = null;
        }
    };

    const stopPolling = (): void => {
        if (pollTimer !== null) {
            clearInterval(pollTimer);
            pollTimer = null;
        }
    };

    const startPolling = (): void => {
        stopPolling();

        pollTimer = setInterval(() => {
            if (document.visibilityState !== 'visible') {
                return;
            }

            if (echoInstance?.connectionStatus() === 'connected') {
                connectionState.value = 'connected';

                return;
            }

            reloadData();
        }, POLL_INTERVAL_MS);
    };

    const teardown = (): void => {
        stopPolling();
        stopCoalescing();

        if (channel !== null) {
            channel.leave();
            channel = null;
        }

        if (echoInstance !== null) {
            echoInstance.disconnect();
            echoInstance = null;
        }

        connectionState.value = 'idle';
    };

    const setup = (id: number): void => {
        teardown();

        const echo = initEcho();
        echoInstance = echo;

        const nextChannel = echo.private(`branch.${id}`);

        channel = nextChannel;

        nextChannel.listen('room.status.updated', scheduleReload);
        nextChannel.listen('reservation.moved', scheduleReload);

        connectionState.value =
            echo.connectionStatus() === 'connected'
                ? 'connected'
                : 'connecting';

        startPolling();
    };

    watch(branchId, (id) => {
        if (!isMounted || typeof window === 'undefined') {
            return;
        }

        if (id === null) {
            teardown();

            return;
        }

        setup(id);
    });

    onMounted(() => {
        isMounted = true;

        if (branchId.value !== null) {
            setup(branchId.value);
        } else {
            startPolling();
        }
    });

    onUnmounted(() => {
        isMounted = false;
        teardown();
    });

    return {
        connectionState,
        stopPolling,
        startPolling,
    };
}
