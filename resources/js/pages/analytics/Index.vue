<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { computed, reactive } from 'vue';
import { useI18n } from 'vue-i18n';
import PageHeader from '@/components/flow/PageHeader.vue';
import Pill from '@/components/flow/Pill.vue';
import StatTile from '@/components/flow/StatTile.vue';
import { useCarDrawer } from '@/composables/useCarDrawer';
import type { AnalyticsCar, AnalyticsFilters } from '@/lib/analytics';
import {
    aging,
    filterCars,
    fullyPaidSales,
    options,
    perStage,
    stillToCollect,
    tiles,
} from '@/lib/analytics';
import { formatMoney } from '@/lib/carDrawer';
import { japanToday } from '@/lib/inland';

defineOptions({ inheritAttrs: false });

/**
 * Analytics (PLAN.md 2.2): filters, tiles, cars and average days per stage
 * against target (SVG), vehicle aging, fully-paid sales and the money
 * still to collect, per currency.
 */
const props = defineProps<{
    cars: AnalyticsCar[];
    stageTargets: { key: string; target: number }[];
}>();

const { t, locale } = useI18n();
const { openCar } = useCarDrawer();
const filters = reactive<AnalyticsFilters>({
    dealer: '',
    country: '',
    stage: '',
    make: '',
});

const shown = computed(() => filterCars(props.cars, filters));
const figures = computed(() => tiles(shown.value));
const byStage = computed(() => perStage(shown.value, props.stageTargets));
const oldest = computed(() => aging(shown.value, japanToday()));
const sales = computed(() => fullyPaidSales(shown.value));
const toCollect = computed(() => stillToCollect(shown.value));

// Chart: bar height by average days, target marked as a line.
const chartMax = computed(() =>
    Math.max(1, ...byStage.value.map((s) => Math.max(s.avgDays, s.target))),
);
const barX = (i: number) => 40 + i * 64;
const y = (days: number) => 170 - (days / chartMax.value) * 140;

const money = (amount: number, currency: string) =>
    formatMoney(amount, currency, locale.value);
const select =
    'h-9 rounded-[9px] border border-line-2 bg-surface px-[11px] text-sm';
</script>

<template>
    <Head :title="t('nav.analytics')" />

    <div class="flex flex-col gap-4 px-6 py-5 max-[620px]:px-4">
        <PageHeader
            :title="t('nav.analytics')"
            :description="t('analytics.subtitle')"
        />

        <div class="flex flex-wrap gap-2">
            <select
                v-model="filters.dealer"
                :class="select"
                :aria-label="t('analytics.dealer')"
            >
                <option value="">{{ t('analytics.allDealers') }}</option>
                <option
                    v-for="o in options(cars, 'dealer')"
                    :key="o"
                    :value="o"
                >
                    {{ o }}
                </option>
            </select>
            <select
                v-model="filters.country"
                :class="select"
                :aria-label="t('analytics.destination')"
            >
                <option value="">{{ t('analytics.allDestinations') }}</option>
                <option
                    v-for="o in options(cars, 'country')"
                    :key="o"
                    :value="o"
                >
                    {{ o }}
                </option>
            </select>
            <select
                v-model="filters.stage"
                :class="select"
                :aria-label="t('analytics.stage')"
            >
                <option value="">{{ t('analytics.allStages') }}</option>
                <option v-for="s in stageTargets" :key="s.key" :value="s.key">
                    {{ t(`stages.${s.key}`) }}
                </option>
            </select>
            <select
                v-model="filters.make"
                :class="select"
                :aria-label="t('analytics.make')"
            >
                <option value="">{{ t('analytics.allMakes') }}</option>
                <option v-for="o in options(cars, 'make')" :key="o" :value="o">
                    {{ o }}
                </option>
            </select>
        </div>

        <div class="grid grid-cols-4 gap-3 max-[820px]:grid-cols-2">
            <StatTile
                :label="t('analytics.tiles.cars')"
                :value="figures.cars"
            />
            <StatTile
                :label="t('analytics.tiles.late')"
                :value="`${figures.latePercent}%`"
                :tone="figures.latePercent > 0 ? 'bad' : 'neutral'"
            />
            <StatTile
                :label="t('analytics.tiles.avgDays')"
                :value="figures.avgDays"
            />
            <StatTile
                :label="t('analytics.tiles.fullyPaid')"
                :value="figures.fullyPaid"
                tone="ok"
            />
        </div>

        <section class="rounded-2xl bg-surface px-4 py-3.5 shadow-card">
            <h2 class="mb-2 text-[15px] font-[650]">
                {{ t('analytics.chartTitle') }}
            </h2>
            <svg
                :viewBox="`0 0 ${40 + stageTargets.length * 64} 210`"
                class="h-auto w-full"
                role="img"
                :aria-label="t('analytics.chartTitle')"
                data-test="stage-chart"
            >
                <line
                    x1="30"
                    :x2="40 + stageTargets.length * 64"
                    y1="170"
                    y2="170"
                    stroke="var(--line-2)"
                />
                <g v-for="(s, i) in byStage" :key="s.key">
                    <rect
                        :x="barX(i)"
                        :y="y(s.avgDays)"
                        width="36"
                        :height="170 - y(s.avgDays)"
                        rx="4"
                        :fill="
                            s.avgDays > s.target
                                ? 'var(--bad)'
                                : `var(--st${i})`
                        "
                    >
                        <title>
                            {{ t(`stages.${s.key}`) }}: {{ s.count }} ·
                            {{ s.avgDays }} / {{ s.target }}
                        </title>
                    </rect>
                    <line
                        :x1="barX(i) - 4"
                        :x2="barX(i) + 40"
                        :y1="y(s.target)"
                        :y2="y(s.target)"
                        stroke="var(--ink-2)"
                        stroke-dasharray="3 3"
                    />
                    <text
                        :x="barX(i) + 18"
                        :y="y(s.avgDays) - 4"
                        text-anchor="middle"
                        font-size="11"
                        fill="var(--ink)"
                    >
                        {{ s.count }}
                    </text>
                    <text
                        :x="barX(i) + 18"
                        y="186"
                        text-anchor="middle"
                        font-size="9"
                        fill="var(--ink-2)"
                    >
                        {{ t(`stages.${s.key}`).slice(0, 10) }}
                    </text>
                </g>
            </svg>
            <p class="text-[11.5px] text-ink-3">
                {{ t('analytics.chartNote') }}
            </p>
        </section>

        <div class="grid grid-cols-2 gap-3 max-[980px]:grid-cols-1">
            <section class="rounded-2xl bg-surface px-4 py-3.5 shadow-card">
                <h2 class="mb-2 text-[15px] font-[650]">
                    {{ t('analytics.aging') }}
                </h2>
                <button
                    v-for="car in oldest"
                    :key="car.id"
                    type="button"
                    class="flex w-full items-center gap-2 border-t border-line py-2 text-left text-[12.5px] first:border-t-0"
                    @click="openCar(car.id)"
                >
                    <span class="font-mono font-semibold text-navy">{{
                        car.folderNo
                    }}</span>
                    <span class="flex-1"
                        >{{ [car.make, car.model].filter(Boolean).join(' ') }} ·
                        {{ t(`stages.${car.stage}`) }}</span
                    >
                    <Pill :tone="car.age > 90 ? 'bad' : 'neutral'">{{
                        t('board.days', { days: car.age })
                    }}</Pill>
                </button>
                <p v-if="oldest.length === 0" class="text-[12.5px] text-ink-2">
                    {{ t('outcomes.empty') }}
                </p>
            </section>

            <section class="rounded-2xl bg-surface px-4 py-3.5 shadow-card">
                <h2 class="mb-2 text-[15px] font-[650]">
                    {{ t('analytics.sales') }}
                </h2>
                <dl class="grid grid-cols-2 gap-2 text-[12.5px]">
                    <template
                        v-for="(amount, currency) in sales"
                        :key="`s-${currency}`"
                    >
                        <dt class="text-ink-2">
                            {{ t('analytics.fullyPaidIn', { currency }) }}
                        </dt>
                        <dd class="text-right font-semibold tabular-nums">
                            {{ money(amount, currency as string) }}
                        </dd>
                    </template>
                    <template
                        v-for="(amount, currency) in toCollect"
                        :key="`c-${currency}`"
                    >
                        <dt class="text-ink-2">
                            {{ t('analytics.toCollectIn', { currency }) }}
                        </dt>
                        <dd
                            class="text-right font-semibold text-bad tabular-nums"
                        >
                            {{ money(amount, currency as string) }}
                        </dd>
                    </template>
                </dl>
                <p
                    v-if="
                        Object.keys(sales).length +
                            Object.keys(toCollect).length ===
                        0
                    "
                    class="text-[12.5px] text-ink-2"
                >
                    {{ t('analytics.noSales') }}
                </p>
                <p class="mt-2 text-[11.5px] text-ink-3">
                    {{ t('analytics.salesNote') }}
                </p>
            </section>
        </div>
    </div>
</template>
