import { ref } from 'vue';

/** The command palette (Ctrl / ⌘ K); it lives once in the app layout. */
const open = ref(false);

export function useCommandPalette() {
    return { open };
}
