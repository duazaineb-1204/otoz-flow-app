<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { Ship } from 'lucide-vue-next';
import { useI18n } from 'vue-i18n';
import PageHeader from '@/components/flow/PageHeader.vue';
import Pill from '@/components/flow/Pill.vue';
import { useCarDrawer } from '@/composables/useCarDrawer';

defineOptions({ inheritAttrs: false });

/**
 * Shipments (PLAN.md 2.2): cars at Forwarder or later, grouped by vessel,
 * with ETD and ETA.
 */
type Vessel = {
    vessel: string | null;
    etd: string | null;
    eta: string | null;
    cars: {
        id: number;
        folderNo: string;
        title: string;
        destination: string | null;
        dealer: string | null;
        stage: string;
        etd: string | null;
        eta: string | null;
        boarded: boolean;
    }[];
};

defineProps<{ vessels: Vessel[]; total: number }>();

const { t } = useI18n();
const { openCar } = useCarDrawer();
</script>

<template>
    <Head :title="t('nav.shipments')" />

    <div class="flex flex-col gap-4 px-6 py-5 max-[620px]:px-4">
        <PageHeader
            :title="t('nav.shipments')"
            :description="t('shipmentsPage.subtitle', { count: total })"
        />

        <p
            v-if="vessels.length === 0"
            class="rounded-2xl bg-surface px-4 py-8 text-center text-ink-2 shadow-card"
        >
            {{ t('shipmentsPage.empty') }}
        </p>

        <section
            v-for="group in vessels"
            :key="group.vessel ?? '-'"
            class="rounded-2xl bg-surface px-4 py-3.5 shadow-card"
            data-test="vessel"
        >
            <div class="mb-2 flex flex-wrap items-center gap-2">
                <Ship class="size-4 text-ink-3" />
                <h2 class="text-[15px] font-[650]">
                    {{ group.vessel ?? t('shipmentsPage.noVessel') }}
                </h2>
                <Pill v-if="group.etd">{{
                    t('today.etd', { date: group.etd })
                }}</Pill>
                <Pill v-if="group.eta" tone="info">{{
                    t('shipmentsPage.eta', { date: group.eta })
                }}</Pill>
                <span class="ml-auto text-[12px] text-ink-3">{{
                    t(
                        'shipmentsPage.cars',
                        { count: group.cars.length },
                        group.cars.length,
                    )
                }}</span>
            </div>
            <button
                v-for="car in group.cars"
                :key="car.id"
                type="button"
                class="flex w-full flex-wrap items-center gap-2 border-t border-line py-2 text-left text-[12.5px]"
                @click="openCar(car.id)"
            >
                <span class="font-mono font-semibold text-navy">{{
                    car.folderNo
                }}</span>
                <span class="min-w-0 flex-1"
                    >{{ car.title
                    }}<template v-if="car.destination">
                        → {{ car.destination }}</template
                    ></span
                >
                <span v-if="car.dealer" class="text-ink-3">{{
                    car.dealer
                }}</span>
                <Pill>{{ t(`stages.${car.stage}`) }}</Pill>
                <Pill v-if="car.boarded" tone="ok">{{
                    t('shipmentsPage.boarded')
                }}</Pill>
            </button>
        </section>
    </div>
</template>
