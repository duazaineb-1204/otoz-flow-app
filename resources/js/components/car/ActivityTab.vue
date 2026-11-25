<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import SegmentedControl from '@/components/flow/SegmentedControl.vue';
import { useInitials } from '@/composables/useInitials';
import type { ActivityFilter } from '@/lib/activity';
import { activityText, filterActivity } from '@/lib/activity';
import { formatMoney } from '@/lib/carDrawer';
import type { CarDetails } from '@/types';

/**
 * Activity (design `activityTab()`): time in each stage against its
 * target, then the feed, newest first, with a filter.
 */
const props = defineProps<{ car: CarDetails }>();

const { t, te, locale } = useI18n();

const money = (amount: string, currency: string): string =>
    formatMoney(amount, currency, locale.value) ?? `${amount} ${currency}`;
const { getInitials } = useInitials();
const page = usePage();

const filter = ref<ActivityFilter>('all');
const entries = computed(() =>
    filterActivity(props.car.activity, filter.value),
);

const position = (stage: string) =>
    page.props.stages.find((s) => s.key === stage)?.position ?? 0;

// Bars on one scale: the longest stretch or target.
const scale = computed(() =>
    Math.max(
        1,
        ...props.car.history.map((h) => Math.max(h.workingDays, h.target)),
    ),
);

const when = (iso: string) =>
    new Date(iso).toLocaleString(locale.value === 'ja' ? 'ja-JP' : 'en-GB', {
        day: 'numeric',
        month: 'short',
        hour: '2-digit',
        minute: '2-digit',
    });
</script>

<template>
    <section
        class="rounded-2xl bg-surface px-4 py-3.5 shadow-card"
        data-test="time-in-stage"
    >
        <h2 class="text-base font-[650]">{{ t('activity.timeInStage') }}</h2>
        <p class="mb-3 text-[12px] text-ink-3">{{ t('activity.timeNote') }}</p>
        <div class="flex flex-col gap-2">
            <div
                v-for="(stretch, index) in car.history"
                :key="index"
                class="grid grid-cols-[110px_1fr_auto] items-center gap-3 text-[12.5px]"
            >
                <span class="truncate">
                    {{ t(`stages.${stretch.stage}`) }}
                    <span v-if="!stretch.exitedAt" class="text-ink-3"
                        >· {{ t('activity.now') }}</span
                    >
                </span>
                <div class="relative h-2 rounded-full bg-surface-2">
                    <i
                        class="absolute inset-y-0 left-0 block rounded-full"
                        :style="{
                            width: `${(100 * stretch.workingDays) / scale}%`,
                            background:
                                stretch.workingDays > stretch.target
                                    ? 'var(--bad)'
                                    : `var(--st${position(stretch.stage)})`,
                        }"
                    />
                    <span
                        class="absolute -top-1 -bottom-1 w-px bg-ink-3"
                        :style="{ left: `${(100 * stretch.target) / scale}%` }"
                        aria-hidden="true"
                    />
                </div>
                <span
                    class="text-[11.5px] tabular-nums"
                    :class="
                        stretch.workingDays > stretch.target
                            ? 'font-semibold text-bad'
                            : 'text-ink-2'
                    "
                >
                    {{
                        t('activity.daysOfTarget', {
                            days: stretch.workingDays,
                            target: stretch.target,
                        })
                    }}
                </span>
            </div>
        </div>
    </section>

    <section
        class="rounded-2xl bg-surface shadow-card"
        data-test="activity-feed"
    >
        <div class="flex flex-wrap items-center gap-2.5 px-4 pt-3.5 pb-2.5">
            <h2 class="text-base font-[650]">{{ t('activity.feed') }}</h2>
            <span class="flex-1" />
            <SegmentedControl
                v-model="filter"
                :label="t('activity.filter')"
                :options="[
                    { value: 'all', label: t('activity.filters.all') },
                    { value: 'stages', label: t('activity.filters.stages') },
                    { value: 'fields', label: t('activity.filters.fields') },
                    {
                        value: 'documents',
                        label: t('activity.filters.documents'),
                    },
                    {
                        value: 'comments',
                        label: t('activity.filters.comments'),
                    },
                ]"
            />
        </div>
        <ol>
            <li
                v-for="entry in entries"
                :key="entry.id"
                class="flex items-start gap-3 border-t border-line px-4 py-2.5"
            >
                <span
                    class="grid size-7 shrink-0 place-items-center rounded-full bg-navy text-[11px] font-bold text-navy-ink"
                    aria-hidden="true"
                    >{{ getInitials(entry.user ?? '?') }}</span
                >
                <div class="min-w-0">
                    <p :class="entry.type === 'stage' && 'font-semibold'">
                        {{ activityText(entry, t, te, money) }}
                    </p>
                    <p class="text-[12px] text-ink-3">{{ when(entry.at) }}</p>
                </div>
            </li>
        </ol>
        <p v-if="!entries.length" class="px-4 py-[22px] text-center text-ink-3">
            {{ t('activity.empty') }}
        </p>
    </section>
</template>
