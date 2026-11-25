<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { AlertTriangle } from 'lucide-vue-next';
import { useI18n } from 'vue-i18n';
import PageHeader from '@/components/flow/PageHeader.vue';
import Pill from '@/components/flow/Pill.vue';
import { Button } from '@/components/ui/button';
import { useCarDrawer } from '@/composables/useCarDrawer';
import { useNewTask } from '@/composables/useNewTask';

defineOptions({ inheritAttrs: false });

/**
 * Finance chase (PLAN.md 2.2): cars at Finance, how much is paid, how long
 * they have waited, the final invoice; "Ask Finance" sends a task.
 */
type Row = {
    id: number;
    folderNo: string;
    title: string;
    dealer: string | null;
    days: number;
    late: boolean;
    status: string | null;
    percentage: number | null;
    byHand: boolean;
    finalInvoice: boolean;
};

defineProps<{ cars: Row[]; fullyPaidByHand: number }>();

const { t } = useI18n();
const { openCar } = useCarDrawer();
const { openNewTask } = useNewTask();

function ask(car: Row): void {
    openNewTask({
        carId: car.id,
        title: t('financeChase.askTitle', { folder: car.folderNo }),
    });
}
</script>

<template>
    <Head :title="t('nav.finance')" />

    <div class="flex flex-col gap-4 px-6 py-5 max-[620px]:px-4">
        <PageHeader
            :title="t('nav.finance')"
            :description="t('financeChase.subtitle', { count: cars.length })"
        />

        <div
            v-if="fullyPaidByHand > 0"
            class="flex items-start gap-2.5 rounded-xl bg-warn-bg px-3.5 py-2.5 text-[12.5px]"
            data-test="by-hand-banner"
        >
            <AlertTriangle class="mt-0.5 size-4 shrink-0 text-warn" />
            {{
                t(
                    'financeChase.byHandBanner',
                    { count: fullyPaidByHand },
                    fullyPaidByHand,
                )
            }}
        </div>

        <section class="overflow-x-auto rounded-2xl bg-surface shadow-card">
            <table class="w-full min-w-[640px] text-[13px]">
                <thead class="text-left text-[11.5px] text-ink-3">
                    <tr>
                        <th class="px-4 py-2 font-semibold">
                            {{ t('carsPage.cols.folder') }}
                        </th>
                        <th class="px-2 py-2 font-semibold">
                            {{ t('carsPage.cols.car') }}
                        </th>
                        <th class="px-2 py-2 font-semibold">
                            {{ t('financeChase.paid') }}
                        </th>
                        <th class="px-2 py-2 font-semibold">
                            {{ t('financeChase.waiting') }}
                        </th>
                        <th class="px-2 py-2 font-semibold">
                            {{ t('financeChase.invoice') }}
                        </th>
                        <th class="px-2 py-2"></th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="car in cars"
                        :key="car.id"
                        class="border-t border-line"
                        :data-test="`chase-${car.id}`"
                    >
                        <td class="px-4 py-2">
                            <button
                                type="button"
                                class="font-mono font-semibold text-navy hover:underline"
                                @click="openCar(car.id)"
                            >
                                {{ car.folderNo }}
                            </button>
                        </td>
                        <td class="px-2 py-2">
                            {{ car.title
                            }}<span v-if="car.dealer" class="text-ink-3">
                                · {{ car.dealer }}</span
                            >
                        </td>
                        <td class="px-2 py-2">
                            <Pill
                                :tone="
                                    car.status === 'fully_paid'
                                        ? 'ok'
                                        : car.status
                                          ? 'warn'
                                          : 'bad'
                                "
                                >{{ car.percentage ?? 0 }}%</Pill
                            >
                            <span
                                v-if="car.byHand"
                                class="ml-1 text-[11px] text-ink-3"
                                >{{ t('payment.byHand') }}</span
                            >
                        </td>
                        <td class="px-2 py-2">
                            <Pill :tone="car.late ? 'bad' : 'neutral'">{{
                                t('board.days', { days: car.days })
                            }}</Pill>
                        </td>
                        <td class="px-2 py-2">
                            {{
                                car.finalInvoice
                                    ? t('financeChase.shared')
                                    : t('financeChase.notShared')
                            }}
                        </td>
                        <td class="px-2 py-2 text-right">
                            <Button
                                size="sm"
                                variant="secondary"
                                @click="ask(car)"
                                >{{ t('financeChase.ask') }}</Button
                            >
                        </td>
                    </tr>
                </tbody>
            </table>
            <p
                v-if="cars.length === 0"
                class="px-4 py-8 text-center text-ink-2"
            >
                {{ t('financeChase.empty') }}
            </p>
        </section>
    </div>
</template>
