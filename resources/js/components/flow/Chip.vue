<script setup lang="ts">
/**
 * Toggle filter chip (design `.chip`), navy when pressed, with an optional
 * count. Use v-model:pressed.
 */
defineProps<{
    count?: number;
}>();

const pressed = defineModel<boolean>('pressed', { default: false });
</script>

<template>
    <button
        type="button"
        :aria-pressed="pressed"
        class="inline-flex items-center gap-1.5 rounded-full border border-line bg-surface px-[11px] py-[5px] text-[12.5px] font-[550] text-ink-2 transition-colors hover:bg-surface-2 aria-pressed:border-navy aria-pressed:bg-navy aria-pressed:text-navy-ink"
        @click="pressed = !pressed"
    >
        <slot />
        <span
            v-if="count !== undefined"
            class="text-[11px] tabular-nums opacity-75"
            >{{ count }}</span
        >
    </button>
</template>
