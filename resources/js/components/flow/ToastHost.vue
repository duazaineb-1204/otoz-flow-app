<script setup lang="ts">
import { useToast } from '@/composables/useToast';

const { toast, undo } = useToast();
</script>

<template>
    <div
        aria-live="polite"
        class="pointer-events-none fixed inset-x-0 bottom-6 z-[90] flex justify-center px-4 max-[820px]:bottom-[84px]"
    >
        <Transition
            enter-active-class="transition duration-150 ease-out"
            enter-from-class="translate-y-2 opacity-0"
            leave-active-class="transition duration-100 ease-in"
            leave-to-class="opacity-0"
        >
            <div
                v-if="toast"
                :key="toast.id"
                role="status"
                class="pointer-events-auto flex max-w-full items-center gap-3 rounded-[10px] bg-ink px-3.5 py-2.5 font-[550] text-bg shadow-lg"
                data-test="toast"
            >
                <span>{{ toast.message }}</span>
                <button
                    v-if="toast.onUndo"
                    type="button"
                    class="font-bold underline"
                    @click="undo"
                >
                    {{ toast.undoLabel ?? 'Undo' }}
                </button>
            </div>
        </Transition>
    </div>
</template>
