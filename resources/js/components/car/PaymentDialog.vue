<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { Lock } from 'lucide-vue-next';
import { reactive, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import PaymentController from '@/actions/App/Http/Controllers/PaymentController';
import SegmentedControl from '@/components/flow/SegmentedControl.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import type { PaymentValue } from '@/lib/stageWork';

/**
 * "Set payment by hand?" (design `paymanual` modal): Partially Paid (how
 * much) or Fully Paid, and why — required. A manual Fully Paid unlocks
 * BL Release and Finance sees it as set by hand.
 */
const props = defineProps<{ carId: number; payment: PaymentValue | null }>();
const open = defineModel<boolean>('open', { required: true });

const { t } = useI18n();

type Status = 'partially_paid' | 'fully_paid';

const form = reactive({
    status: 'fully_paid' as Status,
    percentage: '' as string | number,
    reason: '',
});
const processing = ref(false);
const errors = ref<Record<string, string>>({});

watch(open, (value) => {
    if (value) {
        errors.value = {};
        form.status = 'fully_paid';
        form.percentage = props.payment?.percentage ?? '';
        form.reason = '';
    }
});

function save(): void {
    errors.value = {};
    processing.value = true;

    router.post(
        PaymentController.store.url({ car: props.carId }),
        {
            status: form.status,
            percentage:
                form.status === 'partially_paid' ? form.percentage : null,
            reason: form.reason,
        },
        {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => (open.value = false),
            onError: (e) => (errors.value = e),
            onFinish: () => (processing.value = false),
        },
    );
}
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent data-test="payment-dialog">
            <DialogHeader>
                <DialogTitle>{{ t('payment.title') }}</DialogTitle>
                <DialogDescription class="sr-only">{{
                    t('payment.warning')
                }}</DialogDescription>
            </DialogHeader>

            <div
                class="flex items-start gap-2.5 rounded-xl bg-warn-bg px-3.5 py-2.5 text-[12.5px]"
            >
                <Lock class="mt-0.5 size-4 shrink-0 text-warn" />
                <span>{{ t('payment.warning') }}</span>
            </div>

            <div class="flex flex-col gap-3">
                <div class="flex flex-col gap-[5px]">
                    <span class="text-[12.5px] font-semibold text-ink-2">{{
                        t('payment.status')
                    }}</span>
                    <SegmentedControl
                        v-model="form.status"
                        :options="[
                            {
                                value: 'partially_paid',
                                label: t('opt.partially_paid'),
                            },
                            { value: 'fully_paid', label: t('opt.fully_paid') },
                        ]"
                        :label="t('payment.status')"
                        class="self-start"
                    />
                </div>
                <div
                    v-if="form.status === 'partially_paid'"
                    class="flex flex-col gap-[5px]"
                >
                    <label
                        for="payment-percentage"
                        class="text-[12.5px] font-semibold text-ink-2"
                        >{{ t('payment.percentage') }}</label
                    >
                    <Input
                        id="payment-percentage"
                        v-model="form.percentage"
                        type="number"
                        min="1"
                        max="99"
                        class="w-28 tabular-nums"
                    />
                    <p v-if="errors.percentage" class="text-[12px] text-bad">
                        {{ errors.percentage }}
                    </p>
                </div>
                <div class="flex flex-col gap-[5px]">
                    <label
                        for="payment-reason"
                        class="text-[12.5px] font-semibold text-ink-2"
                        >{{ t('payment.reason') }}</label
                    >
                    <Input
                        id="payment-reason"
                        v-model="form.reason"
                        :placeholder="t('payment.reasonHint')"
                        :class="errors.reason ? 'border-bad' : ''"
                    />
                    <p v-if="errors.reason" class="text-[12px] text-bad">
                        {{ errors.reason }}
                    </p>
                </div>
                <p
                    v-if="errors.payment || errors.status"
                    role="alert"
                    class="text-[12.5px] text-bad"
                >
                    {{ errors.payment ?? errors.status }}
                </p>
            </div>

            <DialogFooter class="gap-2">
                <Button variant="secondary" @click="open = false">{{
                    t('complete.back')
                }}</Button>
                <Button
                    :disabled="
                        processing ||
                        form.reason.trim().length < 3 ||
                        (form.status === 'partially_paid' &&
                            form.percentage === '')
                    "
                    data-test="payment-save"
                    @click="save"
                >
                    <Spinner v-if="processing" />
                    {{ t('payment.save') }}
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
