import { ref } from 'vue';

/**
 * "Set payment by hand": opened from the payment field deep in Stage
 * work, shown by the car drawer (so the drawer stays open behind it).
 */
const open = ref(false);

export function usePaymentDialog() {
    return { paymentOpen: open };
}
