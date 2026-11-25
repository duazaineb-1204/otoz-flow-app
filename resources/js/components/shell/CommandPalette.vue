<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { useMagicKeys, watchDebounced, whenever } from '@vueuse/core';
import { Car, CornerDownLeft, Search } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import SearchController from '@/actions/App/Http/Controllers/SearchController';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { useAddCar } from '@/composables/useAddCar';
import { useCarDrawer } from '@/composables/useCarDrawer';
import { useCommandPalette } from '@/composables/useCommandPalette';
import { useNewTask } from '@/composables/useNewTask';
import {
    alerts,
    analytics,
    board,
    dashboard,
    intercom,
    outcomes,
    shipments,
} from '@/routes';
import { index as carsIndex } from '@/routes/cars';
import { chase as financeChase } from '@/routes/finance';

/**
 * Command palette (Ctrl / ⌘ K, or the top bar's search): find a car by
 * folder, chassis or model, or run an action (Add car, New task, go to a
 * page). Arrow keys and Enter work.
 */
type CarHit = {
    id: number;
    folderNo: string;
    title: string;
    chassisNo: string;
    lifecycle: string;
    stage: string;
};
type Item = { key: string; label: string; hint?: string; run: () => void };

const { t } = useI18n();
const { open } = useCommandPalette();
const { openCar } = useCarDrawer();
const { openAddCar } = useAddCar();
const { openNewTask } = useNewTask();

const query = ref('');
const cars = ref<CarHit[]>([]);
const active = ref(0);

const keys = useMagicKeys({
    passive: false,
    onEventFired(e) {
        if (
            (e.ctrlKey || e.metaKey) &&
            e.key.toLowerCase() === 'k' &&
            e.type === 'keydown'
        ) {
            e.preventDefault();
        }
    },
});
whenever(
    () => keys['Ctrl+K'].value || keys['Meta+K'].value,
    () => (open.value = true),
);

watch(open, (value) => {
    if (value) {
        query.value = '';
        cars.value = [];
        active.value = 0;
    }
});

watchDebounced(
    query,
    async (q) => {
        active.value = 0;

        if (q.trim().length < 2) {
            cars.value = [];

            return;
        }

        const response = await fetch(SearchController.url({ query: { q } }), {
            headers: { Accept: 'application/json' },
        });
        cars.value = (await response.json()).cars;
    },
    { debounce: 200 },
);

const go = (href: { url: string }) => () => router.visit(href.url);

const actions = computed<Item[]>(() => [
    { key: 'add', label: t('palette.addCar'), run: openAddCar },
    { key: 'task', label: t('tasks.new'), run: () => openNewTask() },
    { key: 'today', label: t('nav.today'), run: go(dashboard()) },
    { key: 'board', label: t('nav.board'), run: go(board()) },
    { key: 'cars', label: t('nav.cars'), run: go(carsIndex()) },
    { key: 'intercom', label: t('nav.intercom'), run: go(intercom()) },
    { key: 'finance', label: t('nav.finance'), run: go(financeChase()) },
    { key: 'shipments', label: t('nav.shipments'), run: go(shipments()) },
    { key: 'outcomes', label: t('nav.outcomes'), run: go(outcomes()) },
    { key: 'alerts', label: t('nav.alerts'), run: go(alerts()) },
    { key: 'analytics', label: t('nav.analytics'), run: go(analytics()) },
]);

const items = computed<Item[]>(() => {
    const q = query.value.trim().toLowerCase();
    const carItems = cars.value.map((car) => ({
        key: `car-${car.id}`,
        label: `${car.folderNo} · ${car.title}`,
        hint:
            car.lifecycle === 'active'
                ? t(`stages.${car.stage}`)
                : t(`drawer.lifecycle.${car.lifecycle}`),
        run: () => openCar(car.id),
    }));

    return [
        ...carItems,
        ...actions.value.filter((a) => !q || a.label.toLowerCase().includes(q)),
    ];
});

function run(item: Item | undefined): void {
    if (item) {
        open.value = false;
        item.run();
    }
}

function onKey(e: KeyboardEvent): void {
    if (e.key === 'ArrowDown') {
        active.value = Math.min(active.value + 1, items.value.length - 1);
        e.preventDefault();
    } else if (e.key === 'ArrowUp') {
        active.value = Math.max(active.value - 1, 0);
        e.preventDefault();
    } else if (e.key === 'Enter') {
        run(items.value[active.value]);
        e.preventDefault();
    }
}
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent
            class="top-[15%] translate-y-0 gap-0 p-0 sm:max-w-xl"
            data-test="command-palette"
        >
            <DialogTitle class="sr-only">{{ t('palette.title') }}</DialogTitle>
            <DialogDescription class="sr-only">{{
                t('shell.search')
            }}</DialogDescription>
            <div class="flex items-center gap-2 border-b border-line px-4 py-3">
                <Search class="size-4 text-ink-3" />
                <input
                    v-model="query"
                    autofocus
                    class="flex-1 bg-transparent text-[15px] outline-none"
                    :placeholder="t('shell.search')"
                    :aria-label="t('shell.search')"
                    data-test="palette-input"
                    @keydown="onKey"
                />
            </div>
            <ul class="max-h-[50vh] overflow-auto py-1" role="listbox">
                <li
                    v-for="(item, index) in items"
                    :key="item.key"
                    role="option"
                    :aria-selected="index === active"
                    class="flex cursor-pointer items-center gap-2 px-4 py-2 text-[13px] aria-selected:bg-surface-2"
                    @mouseenter="active = index"
                    @click="run(item)"
                >
                    <Car
                        v-if="item.key.startsWith('car-')"
                        class="size-4 text-ink-3"
                    />
                    <span class="flex-1 truncate">{{ item.label }}</span>
                    <span v-if="item.hint" class="text-[11.5px] text-ink-3">{{
                        item.hint
                    }}</span>
                    <CornerDownLeft
                        v-if="index === active"
                        class="size-3.5 text-ink-3"
                    />
                </li>
                <li
                    v-if="items.length === 0"
                    class="px-4 py-6 text-center text-[13px] text-ink-2"
                >
                    {{ t('palette.nothing') }}
                </li>
            </ul>
        </DialogContent>
    </Dialog>
</template>
