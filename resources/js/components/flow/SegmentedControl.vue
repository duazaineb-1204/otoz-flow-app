<script setup lang="ts" generic="T extends string">
/**
 * Segmented control (design `.seg`): one of a few options, e.g. EN / 日本語,
 * Board / List. Use v-model.
 */
defineProps<{
    options: { value: T; label: string }[];
    label: string;
    size?: 'sm' | 'md';
}>();

const model = defineModel<T>({ required: true });
</script>

<template>
    <div
        role="group"
        :aria-label="label"
        class="inline-flex rounded-[9px] border border-line bg-surface-2 p-0.5"
    >
        <button
            v-for="option in options"
            :key="option.value"
            type="button"
            :aria-pressed="model === option.value"
            :class="[
                'rounded-[7px] font-[550] text-ink-2 transition-colors hover:text-ink aria-pressed:bg-surface aria-pressed:text-ink aria-pressed:shadow-card',
                size === 'md'
                    ? 'px-3.5 py-1.5 text-sm'
                    : 'px-[11px] py-[5px] text-[12.5px]',
            ]"
            @click="model = option.value"
        >
            {{ option.label }}
        </button>
    </div>
</template>
