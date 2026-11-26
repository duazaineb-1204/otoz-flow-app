<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { AlertTriangle, Undo2 } from 'lucide-vue-next';
import { ref } from 'vue';
import { useI18n } from 'vue-i18n';
import PaymentController from '@/actions/App/Http/Controllers/PaymentController';
import Pill from '@/components/flow/Pill.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import type { PaymentsData } from '@/types/car';

/**
 * Payment history (DECISIONS.md D1): every payment, reversal and
 * resolution with who, when and why. A reversal after Fully Paid holds BL
 * Release until the money is in again.
 */
const props = defineProps<{
    carId: number;
    folderNo: string;
    payments: PaymentsData;
    active: boolean;
}>();

const { t, locale } = useI18n();

const mode = ref<'none' | 'reverse' | 'resolve'>('none');
const percentage = ref(0);
const reason = ref('');
const errors = ref<Record<string, string>>({});
const busy = ref(false);

const tone = (kind: string) =>
    kind === 'reversal' ? 'bad' : kind === 'resolved' ? 'ok' : 'info';

function when(iso: string): string {
    return new Date(iso).toLocaleString(
        locale.value === 'ja' ? 'ja-JP' : 'en-GB',
        { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' },
    );
}

function status(value: string | null, share: number | null): string {
    if (value === 'fully_paid') {
        return t('payments.fullyPaid');
    }

    return value === 'partially_paid'
        ? t('payments.partly', { percentage: share ?? 0 })
        : t('payments.unpaid');
}

function open(next: 'reverse' | 'resolve'): void {
    mode.value = next;
    reason.value = '';
    percentage.value = 0;
    errors.value = {};
}

function submit(): void {
    const url =
        mode.value === 'reverse'
            ? PaymentController.reverse.url({ car: props.carId })
            : PaymentController.resolve.url({ car: props.carId });
    const data =
        mode.value === 'reverse'
            ? { percentage: percentage.value, reason: reason.value }
            : { reason: reason.value };

    busy.value = true;
    router.post(url, data, {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => (mode.value = 'none'),
        onError: (e) => (errors.value = e),
        onFinish: () => (busy.value = false),
    });
}
</script>

<template>
    <section
        class="flex flex-col gap-2.5 rounded-xl border border-line px-3.5 py-3"
        data-test="payment-history"
    >
        <div
            v-if="payments.reversalOpen"
            class="flex items-start gap-2.5 rounded-xl bg-bad-bg px-3.5 py-2.5 text-[12.5px]"
            role="alert"
        >
            <AlertTriangle class="mt-0.5 size-4 shrink-0 text-bad" />
            <div>
                <b>{{ t('payments.reversedBanner', { folder: folderNo }) }}</b>
                {{ t('payments.reversedHint') }}
            </div>
        </div>

        <div class="flex flex-wrap items-center justify-between gap-2">
            <h3 class="text-[13px] font-[650]">{{ t('payments.title') }}</h3>
            <div v-if="active && mode === 'none'" class="flex gap-1.5">
                <Button
                    v-if="payments.reversalOpen"
                    size="sm"
                    data-test="payment-resolve"
                    @click="open('resolve')"
                    >{{ t('payments.resolve') }}</Button
                >
                <Button
                    v-else-if="payments.status"
                    size="sm"
                    variant="secondary"
                    data-test="payment-reverse"
                    @click="open('reverse')"
                    ><Undo2 class="size-3.5" />{{
                        t('payments.reverse')
                    }}</Button
                >
            </div>
        </div>

        <form
            v-if="mode !== 'none'"
            class="flex flex-col gap-2 rounded-lg bg-surface-2 p-3"
            @submit.prevent="submit"
        >
            <p class="text-[12px] text-ink-2">
                {{
                    mode === 'reverse'
                        ? t('payments.reverseHelp')
                        : t('payments.resolveHelp')
                }}
            </p>
            <label
                v-if="mode === 'reverse'"
                class="flex items-center gap-2 text-[12.5px]"
            >
                {{ t('payments.stillPaid') }}
                <Input
                    v-model.number="percentage"
                    type="number"
                    min="0"
                    max="99"
                    class="w-20"
                />
                %
            </label>
            <InputError :message="errors.percentage" />
            <Input
                v-model="reason"
                maxlength="500"
                :placeholder="t('payments.reason')"
                :aria-label="t('payments.reason')"
            />
            <InputError :message="errors.reason ?? errors.reversal" />
            <div class="flex gap-1.5">
                <Button
                    type="submit"
                    size="sm"
                    :variant="mode === 'reverse' ? 'destructive' : 'default'"
                    :disabled="busy || reason.trim().length < 3"
                    >{{
                        mode === 'reverse'
                            ? t('payments.confirmReverse')
                            : t('payments.confirmResolve')
                    }}</Button
                >
                <Button
                    type="button"
                    size="sm"
                    variant="ghost"
                    @click="mode = 'none'"
                    >{{ t('payments.cancel') }}</Button
                >
            </div>
        </form>

        <p v-if="!payments.events.length" class="text-[12.5px] text-ink-2">
            {{ t('payments.empty') }}
        </p>
        <ol v-else class="flex flex-col">
            <li
                v-for="event in payments.events"
                :key="event.id"
                class="flex flex-wrap items-start gap-2 border-t border-line py-2 text-[12.5px] first:border-t-0"
            >
                <Pill :tone="tone(event.kind)">{{
                    t(`payments.kinds.${event.kind}`)
                }}</Pill>
                <div class="min-w-0 flex-1">
                    <div>
                        {{ status(event.before, null) }} →
                        <b>{{ status(event.after, event.percentage) }}</b>
                    </div>
                    <div class="text-ink-2">{{ event.reason }}</div>
                </div>
                <span class="text-[11.5px] whitespace-nowrap text-ink-3"
                    >{{ event.user ?? t('activity.someone') }} ·
                    {{ when(event.at) }}</span
                >
            </li>
        </ol>
    </section>
</template>
