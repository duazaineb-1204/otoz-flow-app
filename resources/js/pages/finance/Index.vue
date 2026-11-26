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

type Reversal = { carId: number; folderNo: string; since: string };
type HistoryLine = {
    id: number;
    carId: number;
    folderNo: string;
    kind: 'payment' | 'reversal' | 'resolved';
    after: string | null;
    percentage: number | null;
    reason: string;
    user: string | null;
    at: string;
};

defineProps<{
    cars: Row[];
    fullyPaidByHand: number;
    reversals: Reversal[];
    history: HistoryLine[];
}>();

const { t, locale } = useI18n();

const when = (iso: string) =>
    new Date(iso).toLocaleString(locale.value === 'ja' ? 'ja-JP' : 'en-GB', {
        day: 'numeric',
        month: 'short',
        hour: '2-digit',
        minute: '2-digit',
    });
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
            v-for="reversal in reversals"
            :key="reversal.carId"
            class="flex items-start gap-2.5 rounded-xl bg-bad-bg px-3.5 py-2.5 text-[12.5px]"
            role="alert"
            data-test="reversal-banner"
        >
            <AlertTriangle class="mt-0.5 size-4 shrink-0 text-bad" />
            <div class="flex-1">
                <b>{{
                    t('payments.reversedBanner', { folder: reversal.folderNo })
                }}</b>
                {{ t('payments.reversedHint') }}
            </div>
            <Button
                size="sm"
                variant="secondary"
                @click="openCar(reversal.carId)"
                >{{ t('financeChase.openCar') }}</Button
            >
        </div>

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
            <table class="w-full min-w-[820px] text-[13px]">
                <thead class="text-left text-[11.5px] text-ink-3">
                    <tr>
                        <th class="px-4 py-2 font-semibold">
                            {{ t('carsPage.cols.folder') }}
                        </th>
                        <th class="px-2 py-2 font-semibold">
                            {{ t('carsPage.cols.car') }}
                        </th>
                        <th class="px-2 py-2 font-semibold">
                            {{ t('financeChase.buyer') }}
                        </th>
                        <th class="px-2 py-2 font-semibold">
                            {{ t('financeChase.payment') }}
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
                        <th class="px-2 py-2 text-right font-semibold">
                            {{ t('financeChase.action') }}
                        </th>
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
                            {{ car.title }}
                        </td>
                        <td class="px-2 py-2 text-ink-2">
                            {{ car.dealer ?? '—' }}
                        </td>
                        <td class="px-2 py-2">
                            {{
                                car.status === 'fully_paid'
                                    ? t('payments.fullyPaid')
                                    : car.status
                                      ? t('payments.partly', {
                                            percentage: car.percentage ?? 0,
                                        })
                                      : t('payments.unpaid')
                            }}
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

        <section
            class="rounded-2xl bg-surface px-4 py-3.5 shadow-card"
            data-test="payment-history"
        >
            <h2 class="mb-2 text-[15px] font-[650]">
                {{ t('payments.recent') }}
            </h2>
            <p v-if="!history.length" class="text-[12.5px] text-ink-2">
                {{ t('payments.empty') }}
            </p>
            <ul v-else>
                <li
                    v-for="line in history"
                    :key="line.id"
                    class="flex flex-wrap items-center gap-2 border-t border-line py-2 text-[12.5px] first:border-t-0"
                >
                    <Pill
                        :tone="
                            line.kind === 'reversal'
                                ? 'bad'
                                : line.kind === 'resolved'
                                  ? 'ok'
                                  : 'info'
                        "
                        >{{ t(`payments.kinds.${line.kind}`) }}</Pill
                    >
                    <button
                        type="button"
                        class="font-mono font-semibold text-navy hover:underline"
                        @click="openCar(line.carId)"
                    >
                        {{ line.folderNo }}
                    </button>
                    <span class="min-w-0 flex-1 text-ink-2">{{
                        line.reason
                    }}</span>
                    <span class="text-[11.5px] whitespace-nowrap text-ink-3"
                        >{{ line.user ?? t('activity.someone') }} ·
                        {{ when(line.at) }}</span
                    >
                </li>
            </ul>
        </section>
    </div>
</template>
