<script setup lang="ts">
import { computed } from 'vue';
import { cn } from '@/lib/utils';

/**
 * Small status label (design `.pill`): stage, late, payment, lifecycle …
 * `stage` colours it with that stage's colour (0–10).
 */
export type PillTone = 'neutral' | 'ok' | 'warn' | 'bad' | 'info' | 'navy';

const props = withDefaults(
    defineProps<{
        tone?: PillTone;
        stage?: number;
        class?: string;
    }>(),
    { tone: 'neutral', stage: undefined, class: undefined },
);

const toneClass: Record<PillTone, string> = {
    neutral: 'bg-surface-2 text-ink-2',
    ok: 'bg-ok-bg text-ok',
    warn: 'bg-warn-bg text-warn',
    bad: 'bg-bad-bg text-bad',
    info: 'bg-info-bg text-info',
    navy: 'bg-navy-soft text-navy',
};

const stageStyle = computed(() =>
    props.stage === undefined
        ? undefined
        : {
              color: `var(--st${props.stage})`,
              backgroundColor: `color-mix(in srgb, var(--st${props.stage}) 12%, var(--surface))`,
          },
);
</script>

<template>
    <span
        :class="
            cn(
                'inline-flex items-center gap-[5px] rounded-full px-2 py-0.5 text-[11.5px] font-semibold whitespace-nowrap',
                stage === undefined && toneClass[tone],
                props.class,
            )
        "
        :style="stageStyle"
    >
        <slot />
    </span>
</template>
