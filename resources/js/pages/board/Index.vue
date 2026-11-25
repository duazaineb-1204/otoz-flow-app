<script setup lang="ts">
import { Head, usePage } from '@inertiajs/vue3';
import { refDebounced, useLocalStorage } from '@vueuse/core';
import { Clock, Lock, X } from 'lucide-vue-next';
import { computed, reactive, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import CarCard from '@/components/board/CarCard.vue';
import Chip from '@/components/flow/Chip.vue';
import PageHeader from '@/components/flow/PageHeader.vue';
import Pill from '@/components/flow/Pill.vue';
import SegmentedControl from '@/components/flow/SegmentedControl.vue';
import { Input } from '@/components/ui/input';
import { useCarDrawer } from '@/composables/useCarDrawer';
import { useInitials } from '@/composables/useInitials';
import type { BoardCar, BoardFilters, Office } from '@/lib/board';
import {
    filterCars,
    hasFilters,
    nextActionText,
    NO_FILTERS,
    stageCounts,
    visibleColumns,
} from '@/lib/board';

defineOptions({ inheritAttrs: false });

/**
 * The Board (design `board()`): stage strip, filters, then the cars as
 * columns per stage or as a list. Filtering happens here, on the cars the
 * server sent (BoardQuery).
 */
const props = defineProps<{
    cars: BoardCar[];
}>();

const { t } = useI18n();
const { getInitials } = useInitials();
const { openCar } = useCarDrawer();
const stages = computed(() => usePage().props.stages);

const view = useLocalStorage<'board' | 'list'>('otozflow.boardView', 'board');
const filters = reactive<BoardFilters>({ ...NO_FILTERS });
const query = ref('');
const debouncedQuery = refDebounced(query, 250);

const activeFilters = computed<BoardFilters>(() => ({
    ...filters,
    query: debouncedQuery.value,
}));

const shown = computed(() =>
    filterCars(props.cars, activeFilters.value, stages.value),
);
const counts = computed(() => stageCounts(props.cars));
const columns = computed(() =>
    visibleColumns(stages.value, shown.value, activeFilters.value),
);
const lateCount = computed(() => props.cars.filter((c) => c.late).length);
const blockedCount = computed(
    () => props.cars.filter((c) => c.blockers.length).length,
);
const position = (key: string) =>
    stages.value.find((s) => s.key === key)?.position ?? 0;

const listed = computed(() =>
    [...shown.value].sort(
        (a, b) => position(a.stage) - position(b.stage) || b.days - a.days,
    ),
);

function toggleStage(key: string): void {
    filters.stage = filters.stage === key ? null : key;
}

function clearFilters(): void {
    Object.assign(filters, NO_FILTERS);
    query.value = '';
}

const office = computed<Office>({
    get: () => filters.office,
    set: (value) => (filters.office = value),
});
</script>

<template>
    <Head :title="t('board.title')" />

    <PageHeader
        :title="t('board.title')"
        :description="t('board.summary', { count: cars.length })"
    >
        <template #actions>
            <Input
                v-model="query"
                type="search"
                :placeholder="t('board.filterPlaceholder')"
                :aria-label="t('board.filterLabel')"
                class="w-[220px] max-[820px]:w-full"
                data-test="board-query"
            />
            <SegmentedControl
                v-model="view"
                :label="t('board.view')"
                :options="[
                    { value: 'board', label: t('board.boardView') },
                    { value: 'list', label: t('board.listView') },
                ]"
                data-test="board-view"
            />
        </template>
    </PageHeader>

    <!-- Stage strip -->
    <div
        role="group"
        :aria-label="t('board.stagesLabel')"
        class="grid grid-cols-11 gap-1.5 max-[1100px]:grid-cols-6 max-[820px]:grid-cols-3"
        data-test="stage-strip"
    >
        <button
            v-for="stage in stages"
            :key="stage.key"
            type="button"
            :aria-pressed="filters.stage === stage.key"
            class="flex min-w-0 flex-col gap-0.5 rounded-[10px] border-t-[3px] bg-surface px-2.5 pt-[9px] pb-2 text-left shadow-card"
            :class="stage.alongside && 'border-dashed'"
            :style="{
                borderTopColor: `var(--st${stage.position})`,
                boxShadow:
                    filters.stage === stage.key
                        ? `0 0 0 2px var(--st${stage.position})`
                        : undefined,
            }"
            :data-test="`strip-${stage.key}`"
            @click="toggleStage(stage.key)"
        >
            <span class="truncate text-[11.5px] font-semibold text-ink-2">{{
                t(`stages.${stage.key}`)
            }}</span>
            <span class="text-[20px] font-[650] tabular-nums">{{
                counts[stage.key]?.count ?? 0
            }}</span>
            <span class="min-h-[15px] text-[11px] font-semibold text-bad">{{
                counts[stage.key]?.late
                    ? t('board.lateCount', { count: counts[stage.key].late })
                    : ''
            }}</span>
        </button>
    </div>

    <!-- Filters -->
    <div
        role="group"
        :aria-label="t('board.filtersLabel')"
        class="flex flex-wrap items-center gap-1.5"
    >
        <Chip v-model:pressed="filters.lateOnly" :count="lateCount">
            <Clock class="size-3.5" />{{ t('board.late') }}
        </Chip>
        <Chip v-model:pressed="filters.blockedOnly" :count="blockedCount">
            <Lock class="size-3.5" />{{ t('board.blocked') }}
        </Chip>
        <Chip v-model:pressed="filters.mine">{{ t('board.mine') }}</Chip>
        <SegmentedControl
            v-model="office"
            :label="t('board.office')"
            :options="[
                { value: 'all', label: t('board.allOffices') },
                { value: 'japan', label: t('board.japan') },
                { value: 'pakistan', label: t('board.pakistan') },
            ]"
        />
        <button
            v-if="hasFilters(activeFilters)"
            type="button"
            class="inline-flex items-center gap-1.5 rounded-full border border-line bg-surface px-[11px] py-[5px] text-[12.5px] font-[550] text-ink-2 hover:bg-surface-2"
            data-test="clear-filters"
            @click="clearFilters"
        >
            <X class="size-[13px]" />{{ t('board.clear') }}
        </button>
    </div>

    <p
        v-if="cars.length === 0"
        class="rounded-xl bg-surface px-4 py-[22px] text-center text-ink-3 shadow-card"
    >
        {{ t('board.empty') }}
    </p>

    <!-- Board view -->
    <div
        v-else-if="view === 'board'"
        class="grid auto-cols-[minmax(250px,1fr)] grid-flow-col gap-3 overflow-x-auto pb-2 max-[820px]:auto-cols-[82%]"
        data-test="board-columns"
    >
        <section
            v-for="stage in columns"
            :key="stage.key"
            :aria-label="t(`stages.${stage.key}`)"
            class="flex min-h-[120px] flex-col gap-2 rounded-2xl bg-surface-2 p-2.5"
            :data-test="`column-${stage.key}`"
        >
            <div class="flex items-center gap-2 px-1 pt-0.5 pb-1">
                <span
                    class="size-[9px] shrink-0 rounded-full"
                    :style="{ background: `var(--st${stage.position})` }"
                />
                <b class="text-[13px]">{{ t(`stages.${stage.key}`) }}</b>
                <span
                    class="ml-auto rounded-full bg-surface px-2 py-px text-[11.5px] text-ink-2 tabular-nums"
                    >{{
                        shown.filter((c) => c.stage === stage.key).length
                    }}</span
                >
            </div>
            <div class="px-1 text-[11px] text-ink-3">
                <template v-if="stage.alongside"
                    >{{ t('board.alongside') }} ·
                </template>
                {{ stage.teams.join(' + ') }} ·
                {{ t('board.target', { days: stage.target }) }}
            </div>
            <CarCard
                v-for="car in shown.filter((c) => c.stage === stage.key)"
                :key="car.id"
                :car="car"
                :position="stage.position"
            />
            <p
                v-if="!shown.some((c) => c.stage === stage.key)"
                class="px-4 py-[22px] text-center text-[12.5px] text-ink-3"
            >
                {{ t('board.noCars') }}
            </p>
        </section>
    </div>

    <!-- List view -->
    <div
        v-else
        class="overflow-x-auto rounded-2xl bg-surface shadow-card"
        data-test="board-list"
    >
        <table class="w-full border-collapse text-sm">
            <thead>
                <tr>
                    <th
                        v-for="col in [
                            'folder',
                            'car',
                            'stage',
                            'days',
                            'next',
                            'destination',
                            'owner',
                        ]"
                        :key="col"
                        class="border-b border-line px-3 py-2.5 text-left text-[11.5px] font-semibold tracking-[0.06em] whitespace-nowrap text-ink-3 uppercase"
                    >
                        {{ t(`board.cols.${col}`) }}
                    </th>
                </tr>
            </thead>
            <tbody>
                <tr
                    v-for="car in listed"
                    :key="car.id"
                    tabindex="0"
                    class="cursor-pointer hover:[&>td]:bg-surface-2"
                    :data-test="`list-row-${car.id}`"
                    @click="openCar(car.id)"
                    @keydown.enter="openCar(car.id)"
                >
                    <td class="border-b border-line px-3 py-2.5 font-mono">
                        {{ car.folderNo }}
                    </td>
                    <td class="border-b border-line px-3 py-2.5">
                        {{ [car.make, car.model].filter(Boolean).join(' ') }}
                        <div class="font-mono text-[11.5px] text-ink-3">
                            {{ car.chassisNo }}
                        </div>
                    </td>
                    <td
                        class="border-b border-line px-3 py-2.5 whitespace-nowrap"
                    >
                        <span
                            class="mr-1 inline-block size-[9px] rounded-full"
                            :style="{
                                background: `var(--st${position(car.stage)})`,
                            }"
                        />
                        {{ t(`stages.${car.stage}`) }}
                    </td>
                    <td
                        class="border-b border-line px-3 py-2.5 whitespace-nowrap"
                    >
                        <Pill :tone="car.late ? 'bad' : 'neutral'">{{
                            t('board.days', { days: car.days })
                        }}</Pill>
                        <span class="text-[11.5px] text-ink-3">
                            / {{ car.target }}d</span
                        >
                    </td>
                    <td class="border-b border-line px-3 py-2.5 text-[12.5px]">
                        {{ nextActionText(car.next, t) }}
                    </td>
                    <td class="border-b border-line px-3 py-2.5">
                        {{ car.destination ?? '—' }}
                    </td>
                    <td class="border-b border-line px-3 py-2.5">
                        <span
                            class="grid size-[22px] place-items-center rounded-full text-[9.5px] font-bold"
                            :class="
                                car.owner
                                    ? 'bg-navy text-navy-ink'
                                    : 'border border-dashed border-line-2 text-ink-3'
                            "
                            :title="car.owner?.name ?? t('board.unassigned')"
                            >{{
                                car.owner ? getInitials(car.owner.name) : '?'
                            }}</span
                        >
                    </td>
                </tr>
            </tbody>
        </table>
        <p
            v-if="listed.length === 0"
            class="px-4 py-[22px] text-center text-ink-3"
        >
            {{ t('board.noMatch') }}
        </p>
    </div>
</template>
