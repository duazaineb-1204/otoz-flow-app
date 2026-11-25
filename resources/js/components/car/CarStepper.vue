<script setup lang="ts">
import { useI18n } from 'vue-i18n';
import { stepLabelKey } from '@/lib/carDrawer';
import type { Stage, StageReport } from '@/types';

/**
 * The 11-step stepper (design `.stepper`): done = filled, current = ring,
 * skipped = dashed and struck through, the selected step's label in blue.
 * Clicking a step shows that stage.
 */
defineProps<{
    stages: Stage[];
    report: StageReport[];
    selected: string;
}>();

const emit = defineEmits<{ select: [key: string] }>();

const { t } = useI18n();
</script>

<template>
    <div
        role="group"
        :aria-label="t('drawer.stagesLabel')"
        class="flex gap-1 overflow-x-auto pt-0.5 pb-1"
        data-test="stepper"
    >
        <button
            v-for="(stage, index) in stages"
            :key="stage.key"
            type="button"
            class="flex min-w-[74px] flex-1 flex-col gap-[5px] text-left text-ink-3"
            :aria-current="stage.key === selected ? 'step' : undefined"
            :aria-label="
                t(stepLabelKey(report[index].status), {
                    stage: t(`stages.${stage.key}`),
                })
            "
            :data-status="report[index].status"
            :data-test="`step-${stage.key}`"
            @click="emit('select', stage.key)"
        >
            <i
                class="block h-1.5 rounded-full"
                :style="{
                    background:
                        report[index].status === 'skipped'
                            ? 'repeating-linear-gradient(90deg, var(--line) 0 4px, transparent 4px 8px)'
                            : report[index].status === 'locked'
                              ? 'var(--line)'
                              : `var(--st${stage.position})`,
                    boxShadow:
                        report[index].status === 'current'
                            ? `0 0 0 2px var(--surface), 0 0 0 4px var(--st${stage.position})`
                            : undefined,
                }"
            />
            <span
                class="truncate text-[11px] font-semibold"
                :class="[
                    report[index].status === 'current' && 'text-ink',
                    report[index].status === 'done' && 'text-ink-2',
                    report[index].status === 'skipped' && 'line-through',
                    stage.key === selected && 'text-[var(--accent-blue)]',
                ]"
                >{{ t(`stages.${stage.key}`) }}</span
            >
        </button>
    </div>
</template>
