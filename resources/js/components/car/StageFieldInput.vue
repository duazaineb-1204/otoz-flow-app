<script setup lang="ts">
import type { RequestPayload } from '@inertiajs/core';
import { router } from '@inertiajs/vue3';
import { computed, onUnmounted, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import StageFieldController from '@/actions/App/Http/Controllers/StageFieldController';
import Pill from '@/components/flow/Pill.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { usePaymentDialog } from '@/composables/usePaymentDialog';
import { usePreferences } from '@/composables/usePreferences';
import type { Money, PaymentValue, StageField } from '@/lib/stageWork';
import { fieldLabelKey, optionLabel } from '@/lib/stageWork';

/**
 * One stage field (design `fieldInput()`): the right control for its type,
 * saved as soon as it changes (text on leaving the field). Missing required
 * fields get a red edge and "Required"; locked ones are read-only with the
 * reason as a tooltip. Advanced mode shows the field key.
 */
const props = defineProps<{
    carId: number;
    stage: string;
    field: StageField;
    required: boolean;
}>();

const { t } = useI18n();
const { uiMode } = usePreferences();

const saving = ref(false);
const error = ref<string | null>(null);

// A later successful save (of any field) clears a stale error: the field
// it was about may have changed (e.g. the BL method behind a tracking error).
onUnmounted(router.on('success', () => (error.value = null)));
const id = computed(() => `sf-${props.field.key.replace('.', '-')}`);
const locked = computed(() => props.field.lock !== null);
const { paymentOpen } = usePaymentDialog();
const payment = computed(
    () =>
        (props.field.value as PaymentValue | null) ?? {
            status: null,
            percentage: null,
            source: null,
            reason: null,
            setAt: null,
        },
);
const lockText = computed(() =>
    props.field.lock ? t(`stageWork.locks.${props.field.lock}`) : undefined,
);

// Local copies for text-like inputs, saved on change (blur / Enter).
const text = ref('');
const money = ref<Money>({ amount: '', currency: 'JPY' });

watch(
    () => props.field.value,
    (value) => {
        if (props.field.type === 'money') {
            const m = value as Money | null;
            money.value = {
                amount: m?.amount ?? '',
                currency: m?.currency ?? 'JPY',
            };
        } else {
            text.value =
                value === null || value === undefined ? '' : String(value);
        }
    },
    { immediate: true },
);

function save(value: unknown): void {
    if (locked.value) {
        return;
    }

    error.value = null;
    saving.value = true;

    router.patch(
        StageFieldController.update.url({
            car: props.carId,
            stage: props.stage,
        }),
        { field: props.field.key, value } as unknown as RequestPayload,
        {
            preserveScroll: true,
            preserveState: true,
            onError: (errors) =>
                (error.value =
                    errors.value ??
                    errors['value.amount'] ??
                    errors['value.currency'] ??
                    errors.field ??
                    null),
            onFinish: () => (saving.value = false),
        },
    );
}

function saveText(): void {
    const current = props.field.value === null ? '' : String(props.field.value);

    if (text.value !== current) {
        save(text.value);
    }
}

function saveMoney(): void {
    save(money.value.amount === '' ? null : money.value);
}

const control =
    'h-9 w-full rounded-[9px] border bg-surface px-[11px] text-sm disabled:cursor-not-allowed disabled:opacity-60';
const edge = computed(() => (props.required ? 'border-bad' : 'border-line-2'));
</script>

<template>
    <div
        class="flex flex-col gap-[5px]"
        :title="lockText"
        :data-test="`field-${field.key}`"
    >
        <label
            :for="id"
            class="flex items-center gap-1.5 text-[12.5px] font-semibold text-ink-2"
        >
            {{ t(fieldLabelKey(field.key)) }}
            <Pill
                v-if="required"
                tone="bad"
                class="px-1.5 py-0 text-[10.5px]"
                >{{ t('stageWork.required') }}</Pill
            >
            <span v-if="saving" class="text-[11px] font-normal text-ink-3">{{
                t('stageWork.saving')
            }}</span>
        </label>

        <!-- select / lookup -->
        <select
            v-if="field.type === 'select' || field.type === 'lookup'"
            :id="id"
            :class="[control, edge]"
            :disabled="locked"
            :value="field.value ?? ''"
            @change="save(($event.target as HTMLSelectElement).value || null)"
        >
            <option value="">{{ t('stageWork.choose') }}</option>
            <option
                v-for="option in field.options"
                :key="option.value"
                :value="option.value"
            >
                {{ optionLabel(field, option, t) }}
            </option>
        </select>

        <!-- yes / no: segmented (stored as 'yes'/'no' or true/false) -->
        <div
            v-else-if="field.type === 'yesno' || field.type === 'bool'"
            :id="id"
            role="group"
            class="inline-flex self-start rounded-[9px] border bg-surface-2 p-0.5"
            :class="required ? 'border-bad' : 'border-line'"
        >
            <button
                v-for="option in [
                    {
                        label: t('stageWork.yes'),
                        value: field.type === 'bool' ? true : 'yes',
                    },
                    {
                        label: t('stageWork.no'),
                        value: field.type === 'bool' ? false : 'no',
                    },
                ]"
                :key="String(option.value)"
                type="button"
                :disabled="locked"
                :aria-pressed="field.value === option.value"
                class="rounded-[7px] px-[11px] py-[5px] text-[12.5px] font-[550] text-ink-2 disabled:cursor-not-allowed aria-pressed:bg-surface aria-pressed:text-ink aria-pressed:shadow-card"
                @click="save(option.value)"
            >
                {{ option.label }}
            </button>
        </div>

        <!-- tick -->
        <label
            v-else-if="field.type === 'check'"
            class="flex cursor-pointer items-center gap-2.5"
        >
            <input
                :id="id"
                type="checkbox"
                class="size-[17px] accent-navy"
                :checked="field.value === true"
                :disabled="locked"
                @change="save(($event.target as HTMLInputElement).checked)"
            />
            <span class="text-[12.5px]">{{
                field.value === true
                    ? t('stageWork.ticked')
                    : t('stageWork.notTicked')
            }}</span>
        </label>

        <!-- money: amount + currency -->
        <div v-else-if="field.type === 'money'" class="flex gap-2">
            <Input
                :id="id"
                v-model="money.amount"
                type="number"
                min="0"
                step="any"
                class="flex-1 tabular-nums"
                :class="edge"
                :disabled="locked"
                @change="saveMoney"
            />
            <select
                v-model="money.currency"
                :aria-label="t('a11y.currency')"
                :class="[control, 'w-[88px] border-line-2']"
                :disabled="locked"
                @change="saveMoney"
            >
                <option
                    v-for="code in ['JPY', 'USD', 'EUR', 'GBP']"
                    :key="code"
                    :value="code"
                >
                    {{ code }}
                </option>
            </select>
        </div>

        <!-- payment: set by hand with a reason (design `type==='pay'`) -->
        <div
            v-else-if="field.type === 'payment'"
            :id="id"
            class="flex min-h-9 flex-wrap items-center gap-2"
            data-test="payment"
        >
            <Pill
                :tone="
                    payment.status === 'fully_paid'
                        ? 'ok'
                        : payment.status
                          ? 'warn'
                          : 'bad'
                "
            >
                {{ t(`opt.${payment.status ?? 'not_paid'}`) }}
            </Pill>
            <span class="text-[11.5px] text-ink-3">
                {{ t('payment.paid', { percent: payment.percentage ?? 0 })
                }}<template v-if="payment.source === 'manual'">
                    · {{ t('payment.byHand') }}</template
                >
            </span>
            <Button
                v-if="field.lock === 'payment_by_hand'"
                size="sm"
                variant="ghost"
                class="ml-auto"
                data-test="payment-by-hand"
                @click="paymentOpen = true"
            >
                {{ t('payment.setByHand') }}
            </Button>
            <p
                v-if="payment.reason"
                class="basis-full text-[11.5px] text-ink-3"
                data-test="payment-reason"
            >
                {{ t('payment.why', { reason: payment.reason }) }}
            </p>
        </div>

        <!-- read-only here: changed through Edit identity -->
        <p
            v-else-if="field.type === 'identity'"
            :id="id"
            class="flex h-9 items-center font-mono"
        >
            {{ field.value }}
            <span class="ml-2 font-sans text-[11.5px] text-ink-3">{{
                t('stageWork.identityHint')
            }}</span>
        </p>

        <!-- long text -->
        <textarea
            v-else-if="field.type === 'textarea'"
            :id="id"
            v-model="text"
            rows="3"
            class="min-h-[76px] w-full rounded-[9px] border bg-surface px-[11px] py-[9px] text-sm disabled:cursor-not-allowed disabled:opacity-60"
            :class="edge"
            :disabled="locked"
            @change="saveText"
        />

        <!-- text, email, number, date -->
        <Input
            v-else
            :id="id"
            v-model="text"
            :type="field.type === 'text' ? 'text' : field.type"
            :class="[edge, field.type === 'number' && 'tabular-nums']"
            :disabled="locked"
            @change="saveText"
        />

        <code
            v-if="uiMode === 'advanced'"
            class="font-mono text-[11px] text-ink-3"
            >{{ field.key }}</code
        >
        <p v-if="error" role="alert" class="text-[12px] text-bad">
            {{ error }}
        </p>
    </div>
</template>
