import { router } from '@inertiajs/vue3';
import { ref } from 'vue';
import { urlWithCar } from '@/lib/carDrawer';

/**
 * Opening and closing the car drawer. The car lives in the URL (?car=<id>);
 * the server sends its details as the shared prop `drawer`, so only that
 * prop is reloaded and the page underneath keeps its state.
 */
const minimized = ref(false);
const fullPage = ref(false);

function go(id: number | null): void {
    router.visit(urlWithCar(window.location.href, id), {
        only: ['drawer'],
        preserveState: true,
        preserveScroll: true,
    });
}

export function useCarDrawer() {
    return {
        minimized,
        fullPage,
        openCar(id: number): void {
            minimized.value = false;
            go(id);
        },
        closeCar(): void {
            minimized.value = false;
            fullPage.value = false;
            go(null);
        },
    };
}
