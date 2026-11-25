import { computed, ref } from 'vue';

/**
 * The document dialogs (upload, view, delete). Opened from the Documents
 * tab or a stage panel (e.g. the repair invoice), shown by the car drawer
 * so the drawer stays open behind them.
 */
const upload = ref<{ type: string } | null>(null);
const view = ref<number | null>(null);
const remove = ref<number | null>(null);

export function useDocumentDialogs() {
    return {
        upload,
        view,
        remove,
        anyOpen: computed(
            () =>
                upload.value !== null ||
                view.value !== null ||
                remove.value !== null,
        ),
        openUpload: (type = '') => (upload.value = { type }),
        openView: (id: number) => (view.value = id),
        openRemove: (id: number) => (remove.value = id),
    };
}
