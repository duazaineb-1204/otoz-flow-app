<script setup lang="ts">
import type { InertiaLinkProps } from '@inertiajs/vue3';
import { Link } from '@inertiajs/vue3';

/**
 * Number tile (design `.tile`): a big value, a label, and a coloured left
 * edge for its status. Becomes a link when `href` is given.
 */
type Tone = 'neutral' | 'ok' | 'warn' | 'bad' | 'info';

withDefaults(
    defineProps<{
        value: string | number;
        label: string;
        /** Small line under the number (design: "past their stage target"). */
        sub?: string;
        tone?: Tone;
        href?: NonNullable<InertiaLinkProps['href']>;
    }>(),
    { tone: 'neutral', href: undefined, sub: undefined },
);

const edge: Record<Tone, string> = {
    neutral: 'border-l-transparent',
    ok: 'border-l-ok',
    warn: 'border-l-warn',
    bad: 'border-l-bad',
    info: 'border-l-navy',
};
</script>

<template>
    <component
        :is="href ? Link : 'div'"
        :href="href"
        :class="[
            'flex flex-col gap-1 rounded-[12px] border-l-[3px] bg-surface px-4 py-3.5 text-left shadow-card',
            href &&
                'transition-shadow hover:shadow-[0_0_0_1px_var(--line-2),0_4px_14px_rgba(16,32,56,.08)]',
            edge[tone],
        ]"
    >
        <span class="text-[12.5px] font-[550] text-ink-2">{{ label }}</span>
        <span class="text-[26px] font-[650] tracking-[-0.02em] tabular-nums">{{
            value
        }}</span>
        <span v-if="sub" class="text-[11.5px] text-ink-3">{{ sub }}</span>
        <slot />
    </component>
</template>
