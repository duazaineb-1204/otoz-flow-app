<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import InlandController from '@/actions/App/Http/Controllers/InlandController';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Spinner } from '@/components/ui/spinner';
import type { InlandPanelData } from '@/lib/inland';

/**
 * "Choose another inland company" (design `inlandother` modal): the open
 * request is cancelled and a new one goes out, so the 24-hour reply clock
 * starts again. Flow never picks a company by itself.
 */
const props = defineProps<{ carId: number; inland: InlandPanelData }>();
const open = defineModel<boolean>('open', { required: true });

const { t } = useI18n();
const companyId = ref<number | null>(null);
const processing = ref(false);
const error = ref<string | null>(null);

watch(open, (value) => {
    if (value) {
        companyId.value = null;
        error.value = null;
    }
});

function send(): void {
    error.value = null;
    processing.value = true;

    router.post(
        InlandController.send.url({ car: props.carId }),
        {
            inland_company_id: companyId.value,
            party_mode: props.inland.mode,
            sender_name: props.inland.senderName,
            receiver_name: props.inland.receiverName,
        },
        {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => (open.value = false),
            onError: (errors) =>
                (error.value =
                    errors.inland_company_id ?? errors.inland ?? null),
            onFinish: () => (processing.value = false),
        },
    );
}
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent data-test="inland-another-dialog">
            <DialogHeader>
                <DialogTitle>{{ t('inland.anotherTitle') }}</DialogTitle>
                <DialogDescription>{{
                    t('inland.anotherNote')
                }}</DialogDescription>
            </DialogHeader>

            <div class="flex flex-col gap-[5px]">
                <label
                    for="inland-other-company"
                    class="text-[12.5px] font-semibold text-ink-2"
                    >{{ t('req.inland.company_id') }}</label
                >
                <select
                    id="inland-other-company"
                    v-model="companyId"
                    class="h-9 w-full rounded-[9px] border border-line-2 bg-surface px-[11px] text-sm"
                >
                    <option :value="null">{{ t('stageWork.choose') }}</option>
                    <option
                        v-for="company in inland.companies"
                        :key="company.id"
                        :value="company.id"
                        :disabled="company.id === inland.companyId"
                    >
                        {{ company.name }}
                    </option>
                </select>
            </div>
            <p v-if="error" role="alert" class="text-[12.5px] text-bad">
                {{ error }}
            </p>

            <DialogFooter class="gap-2">
                <Button variant="secondary" @click="open = false">{{
                    t('inland.cancel')
                }}</Button>
                <Button
                    :disabled="processing || companyId === null"
                    data-test="inland-another-send"
                    @click="send"
                >
                    <Spinner v-if="processing" />
                    {{ t('inland.send') }}
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
