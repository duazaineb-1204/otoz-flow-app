<script setup lang="ts">
import type { RequestPayload } from '@inertiajs/core';
import { router } from '@inertiajs/vue3';
import { Check, Gavel, Wrench, X } from 'lucide-vue-next';
import { computed, reactive, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import InspectionController from '@/actions/App/Http/Controllers/InspectionController';
import MoneyInput from '@/components/flow/MoneyInput.vue';
import Pill from '@/components/flow/Pill.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { useDocumentDialogs } from '@/composables/useDocumentDialogs';
import { formatMoney } from '@/lib/carDrawer';
import { japanToday } from '@/lib/inland';
import type { InspectionFailureData } from '@/lib/inspection';
import {
    canMarkRepaired,
    cycleTone,
    failurePhase,
    profitTone,
} from '@/lib/inspection';
import type { Money } from '@/lib/stageWork';

/**
 * "Inspection failed · next action" (design `inspectionPanel()`): choose
 * repair or re-auction (never changed once chosen), work the repair
 * cycle, record the re-inspection, and follow the re-auction to its sale
 * and profit or loss. The repair cycle history sits underneath.
 */
const props = defineProps<{
    carId: number;
    failure: InspectionFailureData;
    editable: boolean;
    /** The repair invoice is on file (Documents). */
    hasInvoice: boolean;
}>();

const emit = defineEmits<{ sell: [] }>();

const { t, locale } = useI18n();
const { openUpload } = useDocumentDialogs();

const phase = computed(() => failurePhase(props.failure));
const processing = ref<string | null>(null);
const errors = ref<Record<string, string>>({});

const empty = (): Money => ({ amount: '', currency: 'JPY' });
const repair = reactive({
    quotedCost: empty(),
    actualCost: empty(),
    repairDate: '',
    notes: '',
});
const reinspection = reactive({ date: japanToday(), cost: empty() });

watch(
    () => props.failure.cycle,
    (cycle) => {
        repair.quotedCost = cycle?.quotedCost
            ? { ...cycle.quotedCost }
            : empty();
        repair.actualCost = cycle?.actualCost
            ? { ...cycle.actualCost }
            : empty();
        repair.repairDate = cycle?.repairDate ?? '';
        repair.notes = cycle?.notes ?? '';
    },
    { immediate: true },
);

function money(value: Money | null): string {
    return value
        ? (formatMoney(value.amount, value.currency, locale.value) ?? '')
        : '—';
}

function send(
    action: 'decide' | 'repair' | 'repairDone' | 'reinspection',
    data: RequestPayload,
    key: string = action,
): void {
    errors.value = {};
    processing.value = key;

    const url = InspectionController[action].url({ car: props.carId });
    const options = {
        preserveScroll: true,
        preserveState: true,
        onError: (e: Record<string, string>) => (errors.value = e),
        onFinish: () => (processing.value = null),
    };

    if (action === 'repair') {
        router.patch(url, data, options);
    } else {
        router.post(url, data, options);
    }
}

/** Save one repair field (money as null when the amount is cleared). */
function saveRepair(
    field: 'quoted_cost' | 'actual_cost' | 'repair_date' | 'notes',
): void {
    const value = {
        quoted_cost: repair.quotedCost.amount === '' ? null : repair.quotedCost,
        actual_cost: repair.actualCost.amount === '' ? null : repair.actualCost,
        repair_date: repair.repairDate || null,
        notes: repair.notes || null,
    }[field];

    send('repair', { [field]: value } as RequestPayload, field);
}

const reasonMissing = computed(() => !props.failure.failReason);
</script>

<template>
    <section
        class="flex flex-col gap-3 rounded-2xl bg-surface px-4 py-3.5 shadow-card"
        data-test="inspection-failure"
    >
        <div class="flex items-center gap-2">
            <h2 class="text-[15px] font-[650]">
                {{ t('inspection.title') }}
            </h2>
            <Pill
                class="ml-auto"
                :tone="phase === 'sold' ? 'warn' : 'bad'"
                data-test="inspection-pill"
            >
                {{ t(`inspection.phase.${phase}`) }}
            </Pill>
        </div>

        <div class="flex flex-col gap-1 text-[12.5px]">
            <span class="font-semibold text-ink-2">{{
                t('req.insp_ship.fail_reason')
            }}</span>
            <span v-if="failure.failReason">{{ failure.failReason }}</span>
            <span v-else class="text-bad">{{
                t('inspection.reasonFirst')
            }}</span>
        </div>

        <!-- Repair or re-auction: Flow never decides on its own. -->
        <template v-if="phase === 'choose' && editable">
            <div class="grid grid-cols-2 gap-3 max-[820px]:grid-cols-1">
                <button
                    v-for="option in [
                        { value: 'repair', icon: Wrench },
                        { value: 're_auction', icon: Gavel },
                    ]"
                    :key="option.value"
                    type="button"
                    class="flex flex-col items-start gap-1 rounded-xl border border-line-2 bg-surface px-3.5 py-3 text-left transition-colors hover:border-navy disabled:cursor-not-allowed disabled:opacity-50"
                    :disabled="reasonMissing || processing !== null"
                    :data-test="`decide-${option.value}`"
                    @click="send('decide', { decision: option.value })"
                >
                    <b class="flex items-center gap-1.5">
                        <Spinner v-if="processing === 'decide'" />
                        <component :is="option.icon" v-else class="size-4" />
                        {{ t(`inspection.decide.${option.value}`) }}
                    </b>
                    <span class="text-[12px] text-ink-2">{{
                        t(`inspection.decide.${option.value}Hint`)
                    }}</span>
                </button>
            </div>
            <p class="text-[11.5px] text-ink-3">
                {{ t('inspection.neverDecides') }}
            </p>
        </template>

        <!-- Repair in progress. -->
        <template v-if="phase === 'repairing' && failure.cycle">
            <p class="text-[12.5px] font-semibold">
                {{ t('inspection.cycle', { number: failure.cycle.number }) }}
            </p>
            <div
                class="grid grid-cols-3 gap-x-4 gap-y-3 max-[820px]:grid-cols-1"
            >
                <div class="flex flex-col gap-[5px]">
                    <label
                        for="repair-quoted"
                        class="text-[12.5px] font-semibold text-ink-2"
                        >{{ t('inspection.quoted') }}</label
                    >
                    <MoneyInput
                        id="repair-quoted"
                        v-model="repair.quotedCost"
                        :disabled="!editable"
                        @change="saveRepair('quoted_cost')"
                    />
                </div>
                <div class="flex flex-col gap-[5px]">
                    <label
                        for="repair-actual"
                        class="text-[12.5px] font-semibold text-ink-2"
                        >{{ t('inspection.actual') }}</label
                    >
                    <MoneyInput
                        id="repair-actual"
                        v-model="repair.actualCost"
                        :disabled="!editable"
                        :invalid="!!errors.actual_cost"
                        @change="saveRepair('actual_cost')"
                    />
                </div>
                <div class="flex flex-col gap-[5px]">
                    <label
                        for="repair-date"
                        class="text-[12.5px] font-semibold text-ink-2"
                        >{{ t('inspection.repairDate') }}</label
                    >
                    <Input
                        id="repair-date"
                        v-model="repair.repairDate"
                        type="date"
                        :max="japanToday()"
                        :disabled="!editable"
                        @change="saveRepair('repair_date')"
                    />
                </div>
            </div>
            <div class="flex flex-col gap-[5px]">
                <label
                    for="repair-notes"
                    class="text-[12.5px] font-semibold text-ink-2"
                    >{{ t('inspection.notes') }}</label
                >
                <textarea
                    id="repair-notes"
                    v-model="repair.notes"
                    rows="2"
                    class="w-full rounded-[9px] border border-line-2 bg-surface px-[11px] py-2 text-sm"
                    :disabled="!editable"
                    @change="saveRepair('notes')"
                />
            </div>
            <div class="flex flex-col gap-[5px]">
                <span class="text-[12.5px] font-semibold text-ink-2">{{
                    t('inspection.approval')
                }}</span>
                <div
                    role="group"
                    :aria-label="t('inspection.approval')"
                    class="inline-flex self-start rounded-[9px] border border-line bg-surface-2 p-0.5"
                >
                    <button
                        v-for="answer in ['yes', 'no'] as const"
                        :key="answer"
                        type="button"
                        :aria-pressed="
                            failure.cycle.customerApproval === answer
                        "
                        :disabled="!editable"
                        class="rounded-[7px] px-[11px] py-[5px] text-[12.5px] font-[550] text-ink-2 aria-pressed:bg-surface aria-pressed:text-ink aria-pressed:shadow-card"
                        :data-test="`approval-${answer}`"
                        @click="
                            send(
                                'repair',
                                { customer_approval: answer },
                                'approval',
                            )
                        "
                    >
                        {{ t(`inspection.approvalAnswer.${answer}`) }}
                    </button>
                </div>
                <div class="flex items-center gap-2 text-[12.5px]">
                    <Pill
                        :tone="hasInvoice ? 'ok' : 'neutral'"
                        data-test="repair-invoice"
                        >{{ t('docs.repair_invoice') }} ·
                        {{
                            hasInvoice
                                ? t('documents.isUploaded')
                                : t('documents.noFile')
                        }}</Pill
                    >
                    <Button
                        v-if="editable"
                        size="sm"
                        variant="ghost"
                        @click="openUpload('repair_invoice')"
                        >{{
                            hasInvoice
                                ? t('documents.replace')
                                : t('documents.upload')
                        }}</Button
                    >
                </div>
            </div>
            <div v-if="editable">
                <Button
                    :disabled="
                        processing !== null ||
                        !canMarkRepaired(failure.cycle) ||
                        !hasInvoice
                    "
                    data-test="repair-done"
                    @click="send('repairDone', {})"
                >
                    <Spinner v-if="processing === 'repairDone'" />
                    <Check v-else class="size-[15px]" />
                    {{
                        failure.cycle.customerApproval === 'no'
                            ? t('inspection.repairDone')
                            : t('inspection.repairDoneReinspect')
                    }}
                </Button>
            </div>
        </template>

        <!-- Waiting for the re-inspection result. -->
        <template v-if="phase === 'awaiting_reinspection' && editable">
            <div
                class="grid grid-cols-2 gap-x-4 gap-y-3 max-[820px]:grid-cols-1"
            >
                <div class="flex flex-col gap-[5px]">
                    <label
                        for="reinspection-date"
                        class="text-[12.5px] font-semibold text-ink-2"
                        >{{ t('req.insp_ship.re_inspection_date') }}</label
                    >
                    <Input
                        id="reinspection-date"
                        v-model="reinspection.date"
                        type="date"
                        :max="japanToday()"
                    />
                    <p
                        v-if="errors.re_inspection_date"
                        class="text-[12px] text-bad"
                    >
                        {{ errors.re_inspection_date }}
                    </p>
                </div>
                <div class="flex flex-col gap-[5px]">
                    <label
                        for="reinspection-cost"
                        class="text-[12.5px] font-semibold text-ink-2"
                        >{{ t('req.insp_ship.re_inspection_cost') }}</label
                    >
                    <MoneyInput
                        id="reinspection-cost"
                        v-model="reinspection.cost"
                        :invalid="!!errors['re_inspection_cost.amount']"
                    />
                </div>
            </div>
            <div class="flex flex-wrap gap-2">
                <Button
                    v-for="result in ['pass', 'failed'] as const"
                    :key="result"
                    :variant="result === 'pass' ? 'default' : 'destructive'"
                    :disabled="
                        processing !== null ||
                        !reinspection.date ||
                        reinspection.cost.amount === ''
                    "
                    :data-test="`reinspection-${result}`"
                    @click="
                        send(
                            'reinspection',
                            {
                                result,
                                re_inspection_date: reinspection.date,
                                re_inspection_cost: reinspection.cost,
                            },
                            result,
                        )
                    "
                >
                    <Spinner v-if="processing === result" />
                    <Check v-else-if="result === 'pass'" class="size-[15px]" />
                    <X v-else class="size-[15px]" />
                    {{ t(`inspection.reinspection.${result}`) }}
                </Button>
            </div>
        </template>
        <p
            v-else-if="phase === 'awaiting_reinspection'"
            class="text-[12.5px] text-ink-2"
        >
            {{ t('inspection.phase.awaiting_reinspection') }}
        </p>

        <p
            v-if="phase === 'passed' || phase === 'declined'"
            class="rounded-xl bg-info-bg px-3.5 py-2.5 text-[12.5px]"
            :data-test="`inspection-${phase}`"
        >
            {{ t(`inspection.next.${phase}`) }}
        </p>

        <!-- Re-auction: waiting for the sale, then the result. -->
        <template v-if="failure.reauction">
            <dl
                class="grid grid-cols-2 gap-x-4 gap-y-2 text-[12.5px] max-[820px]:grid-cols-1"
                data-test="reauction"
            >
                <div>
                    <dt class="font-semibold text-ink-2">
                        {{ t('inspection.sale.purchasePrice') }}
                    </dt>
                    <dd>{{ money(failure.reauction.purchasePrice) }}</dd>
                </div>
                <template v-if="phase === 'sold'">
                    <div>
                        <dt class="font-semibold text-ink-2">
                            {{ t('inspection.sale.salePrice') }}
                        </dt>
                        <dd>
                            {{ money(failure.reauction.salePrice) }} ·
                            {{ failure.reauction.saleDate }}
                        </dd>
                    </div>
                    <div>
                        <dt class="font-semibold text-ink-2">
                            {{ t('inspection.sale.method') }}
                        </dt>
                        <dd>
                            {{
                                t(
                                    `inspection.sale.methods.${failure.reauction.saleMethod}`,
                                )
                            }}
                            ·
                            {{
                                failure.reauction.buyer ??
                                [
                                    failure.reauction.auctionSite,
                                    failure.reauction.lotNo,
                                ]
                                    .filter(Boolean)
                                    .join(' · ')
                            }}
                        </dd>
                    </div>
                    <div>
                        <dt class="font-semibold text-ink-2">
                            {{ t('inspection.sale.profitLoss') }}
                        </dt>
                        <dd>
                            <Pill
                                v-if="failure.reauction.profitLoss"
                                :tone="profitTone(failure.reauction.profitLoss)"
                                data-test="profit-loss"
                                >{{ money(failure.reauction.profitLoss) }}</Pill
                            >
                            <span v-else class="text-ink-3">{{
                                t('inspection.sale.noProfitLoss')
                            }}</span>
                        </dd>
                    </div>
                </template>
            </dl>
            <div v-if="phase === 'reauction' && editable">
                <Button data-test="record-sale" @click="emit('sell')">
                    <Gavel class="size-[15px]" />
                    {{ t('inspection.sale.record') }}
                </Button>
            </div>
        </template>

        <p
            v-for="(message, key) in errors"
            :key="key"
            role="alert"
            class="text-[12.5px] text-bad"
        >
            {{ message }}
        </p>

        <!-- Every repair cycle. -->
        <div v-if="failure.cycles.length" data-test="repair-history">
            <p class="mb-1.5 text-[12.5px] font-semibold text-ink-2">
                {{ t('inspection.history') }}
            </p>
            <table class="w-full text-[12.5px]">
                <thead class="text-left text-ink-3">
                    <tr>
                        <th class="py-1 font-semibold">
                            {{ t('inspection.col.cycle') }}
                        </th>
                        <th class="py-1 text-right font-semibold">
                            {{ t('inspection.col.cost') }}
                        </th>
                        <th class="py-1 pl-4 font-semibold">
                            {{ t('inspection.col.date') }}
                        </th>
                        <th class="py-1 font-semibold">
                            {{ t('inspection.col.result') }}
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="row in failure.cycles"
                        :key="row.number"
                        class="border-t border-line"
                    >
                        <td class="py-1.5">{{ row.number }}</td>
                        <td class="py-1.5 text-right tabular-nums">
                            {{ money(row.actualCost) }}
                        </td>
                        <td class="py-1.5 pl-4">{{ row.repairDate ?? '—' }}</td>
                        <td class="py-1.5">
                            <Pill :tone="cycleTone(row)">{{
                                t(`inspection.cycleStatus.${row.status}`)
                            }}</Pill>
                        </td>
                    </tr>
                </tbody>
            </table>
            <p
                v-if="failure.totalRepairCost"
                class="mt-1.5 text-[11.5px] text-ink-3"
            >
                {{
                    t('inspection.total', {
                        amount: money(failure.totalRepairCost),
                    })
                }}
            </p>
        </div>
    </section>
</template>
