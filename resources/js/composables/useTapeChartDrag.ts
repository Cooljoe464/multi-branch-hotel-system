import { ref, type Ref } from 'vue';
import type { ReservationData, UnassignedReservation } from '@/types/tape';

export type TapeDragSource =
    | { kind: 'move'; reservation: ReservationData; fromRoomId: number }
    | { kind: 'assign'; reservation: UnassignedReservation };

export type TapeDragSession = {
    source: TapeDragSource;
    x: number;
    y: number;
};

type DragListener = (
    session: TapeDragSession | null,
    overRoomId: number | null,
) => void;

const session = ref<TapeDragSession | null>(null);
const overRoomId = ref<number | null>(null);

let source: TapeDragSource | null = null;
let startX = 0;
let startY = 0;
let dragging = false;
let dragJustHappened = false;
let rafId = 0;
let listener: DragListener | null = null;

function resolveOver(x: number, y: number): number | null {
    if (typeof document === 'undefined') {
        return null;
    }

    const element = document.elementFromPoint(x, y);
    const row = element?.closest('[data-tape-room-id]') as HTMLElement | null;

    if (!row) {
        return null;
    }

    const raw = row.dataset['tapeRoomId'];
    const id = raw === undefined ? Number.NaN : Number(raw);

    return Number.isFinite(id) ? id : null;
}

function setOver(x: number, y: number): void {
    if (!dragging) {
        return;
    }

    window.cancelAnimationFrame(rafId);
    rafId = window.requestAnimationFrame(() => {
        overRoomId.value = resolveOver(x, y);
        listener?.(session.value, overRoomId.value);
    });
}

function handleMove(event: PointerEvent): void {
    if (!dragging) {
        return;
    }

    const deltaX = event.clientX - startX;
    const deltaY = event.clientY - startY;

    if (!dragging && Math.abs(deltaX) < 5 && Math.abs(deltaY) < 5) {
        return;
    }

    dragging = true;
    dragJustHappened = true;
    window.cancelAnimationFrame(rafId);
    rafId = window.requestAnimationFrame(() =>
        setOver(event.clientX, event.clientY),
    );
}

function cleanupListeners(): void {
    window.removeEventListener('pointermove', handleMove);
    window.removeEventListener('pointerup', handleUp);
    window.removeEventListener('pointercancel', handleCancel);
    window.removeEventListener('click', handleClickCapture, true);

    window.cancelAnimationFrame(rafId);
}

function handleClickCapture(event: Event): void {
    if (!dragJustHappened) {
        return;
    }

    dragJustHappened = false;
    event.stopPropagation();
    event.preventDefault();
}

function handleUp(event: PointerEvent): void {
    cleanupListeners();

    const wasDragging = dragging;
    const sourceSnapshot = source;
    const over = overRoomId.value;

    dragging = false;
    source = null;
    session.value = null;
    overRoomId.value = null;

    if (wasDragging && sourceSnapshot && listener) {
        listener(
            { source: sourceSnapshot, x: event.clientX, y: event.clientY },
            over,
        );
    }
}

function handleCancel(): void {
    cleanupListeners();

    dragging = false;
    source = null;
    session.value = null;
    overRoomId.value = null;
}

function begin(
    event: PointerEvent,
    nextSource: TapeDragSource,
    enabledRef: Ref<boolean>,
): void {
    if (!enabledRef.value || event.button !== 0) {
        return;
    }

    source = nextSource;
    startX = event.clientX;
    startY = event.clientY;
    dragging = false;
    dragJustHappened = false;

    window.addEventListener('pointermove', handleMove);
    window.addEventListener('pointerup', handleUp);
    window.addEventListener('pointercancel', handleCancel);
    window.addEventListener('click', handleClickCapture, true);
}

export function useTapeChartDrag(enabledRef: Ref<boolean>) {
    const setListenerRef = (next: DragListener | null): void => {
        listener = next;
    };

    const stopRef = (): void => {
        cleanupListeners();

        dragging = false;
        source = null;
        session.value = null;
        overRoomId.value = null;
    };

    const beginRef = (
        event: PointerEvent,
        nextSource: TapeDragSource,
    ): void => {
        begin(event, nextSource, enabledRef);
    };

    return {
        session,
        overRoomId,
        begin: beginRef,
        stop: stopRef,
        setListener: setListenerRef,
        isDragging: (): boolean => dragging,
        getEnabled: (): boolean => enabledRef.value,
    };
}
