import { ref } from 'vue';

/**
 * Opens the New task dialog from anywhere (Intercom, a car's chat "Assign
 * as task", Finance chase "Ask Finance"). It lives once in the app layout.
 */
export type NewTaskDraft = {
    carId?: number | null;
    title?: string;
    description?: string;
    assignees?: number[];
};

const draft = ref<NewTaskDraft | null>(null);

export function useNewTask() {
    return {
        draft,
        openNewTask: (value: NewTaskDraft = {}) => (draft.value = { ...value }),
        closeNewTask: () => (draft.value = null),
    };
}
