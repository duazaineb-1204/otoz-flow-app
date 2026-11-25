<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { computed, reactive, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import DispatchController from '@/actions/App/Http/Controllers/DispatchController';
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
import type { DispatchData, DispatchMethod } from '@/lib/dispatch';
import { canRecordDispatch, preselected } from '@/lib/dispatch';
import { japanToday } from '@/lib/inland';

/**
 * "Record a dispatch" (design `dispatch` modal): which papers, courier or
 * email/WhatsApp, the tracking number (courier), date and recipient.
 */
const props = defineProps<{ carId: number; dispatch: DispatchData }>();
const open = defineModel<boolean>('open', { required: true });

const { t } = useI18n();

const form = reactive({
    documents: [] as string[],
    method: 'courier' as DispatchMethod,
    trackingNo: '',
    sentTo: '',
    dispatchedOn: japanToday(),
});
const processing = ref(false);
const errors = ref<Record<string, string>>({});

watch(open, (value) => {
    if (value) {
        errors.value = {};
        form.documents = preselected(props.dispatch);
        form.method = 'courier';
        form.trackingNo = '';
        form.sentTo =
            props.dispatch.sentTo ?? props.dispatch.defaultSentTo ?? '';
        form.dispatchedOn = japanToday();
    }
});

const methods = computed(() => [
    { value: 'courier' as const, label: t('dispatch.methods.courier') },
    {
        value: 'email_whatsapp' as const,
        label: t('dispatch.methods.email_whatsapp'),
    },
]);

function save(): void {
    errors.value = {};
    processing.value = true;

    router.post(
        DispatchController.store.url({ car: props.carId }),
        {
            documents: form.documents,
            method: form.method,
            tracking_no:
                form.method === 'courier' ? form.trackingNo.trim() : null,
            sent_to: form.sentTo.trim() || null,
            dispatched_on: form.dispatchedOn,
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
        <DialogContent data-test="dispatch-dialog">
            <DialogHeader>
                <DialogTitle>{{ t('dispatch.dialogTitle') }}</DialogTitle>
                <DialogDescription>{{
                    t('dispatch.receiptNote')
                }}</DialogDescription>
            </DialogHeader>

            <div class="flex flex-col gap-3">
                <fieldset class="flex flex-col gap-1.5">
                    <legend class="mb-1 text-[12.5px] font-semibold text-ink-2">
                        {{ t('dispatch.inThis') }}
                    </legend>
                    <div class="grid grid-cols-2 gap-2">
                        <label
                            v-for="doc in dispatch.choices"
                            :key="doc"
                            class="flex cursor-pointer items-center gap-2 text-[12.5px]"
                        >
                            <input
                                v-model="form.documents"
                                type="checkbox"
                                :value="doc"
                                class="size-[16px] accent-navy"
                                :data-test="`dispatch-doc-${doc}`"
                            />
                            {{ t(`dispatch.documents.${doc}`) }}
                        </label>
                    </div>
                </fieldset>

                <SegmentedControl
                    v-model="form.method"
                    :options="methods"
                    :label="t('dispatch.col.method')"
                    class="self-start"
                />

                <div class="grid grid-cols-2 gap-3">
                    <div
                        v-if="form.method === 'courier'"
                        class="flex flex-col gap-[5px]"
                    >
                        <label
                            for="dispatch-tracking"
                            class="text-[12.5px] font-semibold text-ink-2"
                            >{{ t('dispatch.tracking') }}</label
                        >
                        <Input
                            id="dispatch-tracking"
                            v-model="form.trackingNo"
                            class="font-mono"
                            placeholder="DHL …"
                            :class="errors.tracking_no ? 'border-bad' : ''"
                        />
                    </div>
                    <div class="flex flex-col gap-[5px]">
                        <label
                            for="dispatch-date"
                            class="text-[12.5px] font-semibold text-ink-2"
                            >{{ t('dispatch.col.date') }}</label
                        >
                        <Input
                            id="dispatch-date"
                            v-model="form.dispatchedOn"
                            type="date"
                            :max="japanToday()"
                        />
                    </div>
                    <div class="col-span-2 flex flex-col gap-[5px]">
                        <label
                            for="dispatch-to"
                            class="text-[12.5px] font-semibold text-ink-2"
                            >{{ t('dispatch.sentTo') }}</label
                        >
                        <Input id="dispatch-to" v-model="form.sentTo" />
                    </div>
                </div>

                <p
                    v-for="(message, key) in errors"
                    :key="key"
                    role="alert"
                    class="text-[12.5px] text-bad"
                >
                    {{ message }}
                </p>
            </div>

            <DialogFooter class="gap-2">
                <Button variant="secondary" @click="open = false">{{
                    t('inland.cancel')
                }}</Button>
                <Button
                    :disabled="processing || !canRecordDispatch(form)"
                    data-test="dispatch-save"
                    @click="save"
                >
                    <Spinner v-if="processing" />
                    {{ t('dispatch.save') }}
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
