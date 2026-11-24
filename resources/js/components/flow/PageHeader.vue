<script setup lang="ts">
/**
 * Page heading (design `.ph`): optional eyebrow, the title, a sub-line,
 * and actions on the right.
 */
defineProps<{
    title: string;
    eyebrow?: string;
    description?: string;
}>();
</script>

<template>
    <header class="flex flex-wrap items-end gap-3">
        <div class="min-w-0">
            <p v-if="eyebrow" class="text-eyebrow">{{ eyebrow }}</p>
            <h1 class="text-[24px] font-[650] tracking-[-0.01em]">
                {{ title }}
            </h1>
            <p v-if="description" class="mt-1 max-w-[70ch] text-ink-2">
                {{ description }}
            </p>
        </div>
        <div v-if="$slots.actions" class="ml-auto flex flex-wrap gap-2">
            <slot name="actions" />
        </div>
    </header>
</template>
