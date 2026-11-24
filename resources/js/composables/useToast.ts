import { readonly, ref } from 'vue';

/**
 * One toast at a time, bottom centre (design `.toast`), gone after 4.2 s.
 * An optional Undo runs `onUndo` and closes the toast.
 */
export type Toast = {
    id: number;
    message: string;
    undoLabel?: string;
    onUndo?: () => void;
};

const DURATION_MS = 4200;

const current = ref<Toast | null>(null);
let nextId = 1;
let timer: ReturnType<typeof setTimeout> | undefined;

function dismiss(): void {
    clearTimeout(timer);
    current.value = null;
}

function show(
    message: string,
    options: { undoLabel?: string; onUndo?: () => void } = {},
): void {
    clearTimeout(timer);
    current.value = { id: nextId++, message, ...options };
    timer = setTimeout(dismiss, DURATION_MS);
}

function undo(): void {
    const onUndo = current.value?.onUndo;
    dismiss();
    onUndo?.();
}

export function useToast() {
    return { toast: readonly(current), show, dismiss, undo };
}
