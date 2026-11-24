import { readonly, ref } from 'vue';

/**
 * Opens the Add Car dialog from anywhere: + New, Today, the "n" key.
 * The dialog itself lives once in the app layout.
 */
const open = ref(false);

export function useAddCar() {
    return {
        isOpen: readonly(open),
        openAddCar: () => (open.value = true),
        closeAddCar: () => (open.value = false),
        setOpen: (value: boolean) => (open.value = value),
    };
}
