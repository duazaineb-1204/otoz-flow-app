<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { watchDebounced } from '@vueuse/core';
import { Plus } from 'lucide-vue-next';
import { reactive } from 'vue';
import { useI18n } from 'vue-i18n';
import Chip from '@/components/flow/Chip.vue';
import PageHeader from '@/components/flow/PageHeader.vue';
import Pill from '@/components/flow/Pill.vue';
import SegmentedControl from '@/components/flow/SegmentedControl.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useAddCar } from '@/composables/useAddCar';
import { useCarDrawer } from '@/composables/useCarDrawer';
import { index as carsIndex } from '@/routes/cars';

defineOptions({ inheritAttrs: false });

/**
 * Cars (PLAN.md 2.2): every car, any lifecycle; search by folder, chassis,
 * country or everything; lifecycle chips; sort; a table that opens the car.
 */
type Row = {
    id: number;
    folderNo: string;
    title: string;
    chassisNo: string;
    destination: string | null;
    lifecycle: string;
    stage: string;
    owner: string | null;
    dealer: string | null;
    payment: string | null;
    paid: number | null;
    reversed: boolean;
    days: number | null;
    purchaseDate: string | null;
};
type Mode = 'all' | 'folder' | 'chassis' | 'country';
type Chip =
    | 'all'
    | 'active'
    | 'partially_completed'
    | 'fully_completed'
    | 'cancelled'
    | 'reauction'
    | 'archive';
type Sort = 'newest' | 'oldest' | 'folder' | 'stage';

const props = defineProps<{
    cars: {
        data: Row[];
        total: number;
        current_page: number;
        last_page: number;
        prev_page_url: string | null;
        next_page_url: string | null;
    };
    counts: Record<Chip, number>;
    filters: { q: string; mode: Mode; chip: Chip; sort: Sort };
}>();

const { t } = useI18n();
const { openAddCar } = useAddCar();
const { openCar } = useCarDrawer();
const form = reactive({ ...props.filters });
const chips: Chip[] = [
    'all',
    'active',
    'partially_completed',
    'fully_completed',
    'cancelled',
    'reauction',
    'archive',
];

function load(): void {
    router.get(
        carsIndex.url(),
        { ...form, q: form.q || undefined },
        { preserveState: true, preserveScroll: true, replace: true },
    );
}

watchDebounced(() => [form.q, form.mode, form.chip, form.sort], load, {
    debounce: 300,
});

const lifecycleTone = (lifecycle: string) =>
    lifecycle === 'active'
        ? 'neutral'
        : lifecycle === 'cancelled'
          ? 'bad'
          : 'ok';
</script>

<template>
    <Head :title="t('nav.cars')" />

    <div class="flex flex-col gap-4 px-6 py-5 max-[620px]:px-4">
        <PageHeader
            :title="t('nav.cars')"
            :description="t('carsPage.subtitle', { count: cars.total })"
        >
            <template #actions>
                <Button data-test="cars-add-car" @click="openAddCar">
                    <Plus class="size-4" />{{ t('today.addCar') }}
                </Button>
            </template>
        </PageHeader>

        <div class="flex flex-wrap items-center gap-2">
            <Input
                v-model="form.q"
                type="search"
                class="w-72 max-w-full"
                :placeholder="t('carsPage.search')"
                :aria-label="t('carsPage.search')"
                data-test="cars-search"
            />
            <SegmentedControl
                v-model="form.mode"
                :options="
                    (['all', 'folder', 'chassis', 'country'] as const).map(
                        (m) => ({ value: m, label: t(`carsPage.modes.${m}`) }),
                    )
                "
                :label="t('carsPage.searchIn')"
            />
            <select
                v-model="form.sort"
                class="ml-auto h-9 rounded-[9px] border border-line-2 bg-surface px-[11px] text-sm"
                :aria-label="t('carsPage.sort')"
            >
                <option
                    v-for="s in ['newest', 'oldest', 'folder', 'stage']"
                    :key="s"
                    :value="s"
                >
                    {{ t(`carsPage.sorts.${s}`) }}
                </option>
            </select>
        </div>

        <div class="flex flex-wrap gap-1.5">
            <Chip
                v-for="key in chips"
                :key="key"
                :pressed="form.chip === key"
                :count="counts[key]"
                @click="form.chip = key"
                >{{ t(`carsPage.chips.${key}`) }}</Chip
            >
        </div>

        <section class="overflow-x-auto rounded-2xl bg-surface shadow-card">
            <table class="w-full min-w-[720px] text-[13px]">
                <thead class="text-left text-[11.5px] text-ink-3">
                    <tr>
                        <th class="px-4 py-2 font-semibold">
                            {{ t('carsPage.cols.folder') }}
                        </th>
                        <th class="px-2 py-2 font-semibold">
                            {{ t('carsPage.cols.car') }}
                        </th>
                        <th class="px-2 py-2 font-semibold">
                            {{ t('carsPage.cols.status') }}
                        </th>
                        <th class="px-2 py-2 font-semibold">
                            {{ t('carsPage.cols.destination') }}
                        </th>
                        <th class="px-2 py-2 font-semibold">
                            {{ t('carsPage.cols.dealer') }}
                        </th>
                        <th class="px-2 py-2 font-semibold">
                            {{ t('carsPage.cols.payment') }}
                        </th>
                        <th class="px-2 py-2 text-right font-semibold">
                            {{ t('carsPage.cols.days') }}
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="car in cars.data"
                        :key="car.id"
                        class="cursor-pointer border-t border-line hover:bg-surface-2"
                        :data-test="`car-row-${car.id}`"
                        @click="openCar(car.id)"
                    >
                        <td class="px-4 py-2 font-mono font-semibold text-navy">
                            {{ car.folderNo }}
                        </td>
                        <td class="px-2 py-2">
                            {{ car.title }}
                            <span
                                class="block font-mono text-[11px] text-ink-3"
                                >{{ car.chassisNo }}</span
                            >
                        </td>
                        <td class="px-2 py-2">
                            <Pill :tone="lifecycleTone(car.lifecycle)">{{
                                car.lifecycle === 'active'
                                    ? t(`stages.${car.stage}`)
                                    : t(`drawer.lifecycle.${car.lifecycle}`)
                            }}</Pill>
                        </td>
                        <td class="px-2 py-2">{{ car.destination ?? '—' }}</td>
                        <td class="px-2 py-2 text-ink-2">
                            {{ car.dealer ?? '—' }}
                        </td>
                        <td class="px-2 py-2">
                            <Pill v-if="car.reversed" tone="bad">{{
                                t('payments.kinds.reversal')
                            }}</Pill>
                            <Pill
                                v-else-if="car.payment"
                                :tone="
                                    car.payment === 'fully_paid' ? 'ok' : 'warn'
                                "
                                >{{ car.paid ?? 0 }}%</Pill
                            >
                            <span v-else class="text-ink-3">—</span>
                        </td>
                        <td class="px-2 py-2 text-right tabular-nums">
                            {{ car.days ?? '—' }}
                        </td>
                    </tr>
                </tbody>
            </table>
            <p
                v-if="cars.data.length === 0"
                class="px-4 py-8 text-center text-ink-2"
            >
                {{ t('carsPage.empty') }}
            </p>
        </section>

        <nav
            v-if="cars.last_page > 1"
            class="flex items-center justify-center gap-3 text-[12.5px]"
        >
            <Link
                v-if="cars.prev_page_url"
                :href="cars.prev_page_url"
                preserve-scroll
                class="text-navy"
                >← {{ t('carsPage.prev') }}</Link
            >
            <span class="text-ink-3">{{
                t('carsPage.page', {
                    page: cars.current_page,
                    pages: cars.last_page,
                })
            }}</span>
            <Link
                v-if="cars.next_page_url"
                :href="cars.next_page_url"
                preserve-scroll
                class="text-navy"
                >{{ t('carsPage.next') }} →</Link
            >
        </nav>
    </div>
</template>
