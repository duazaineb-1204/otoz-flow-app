<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { Ban } from 'lucide-vue-next';
import { ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import LifecycleController from '@/actions/App/Http/Controllers/LifecycleController';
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

/**
 * "Cancel 26-xxx?" (design `cancel` modal): a reason from the list and a
 * note. The car leaves the board for Outcomes → Cancelled; the
 * cancellation can be released later.
 */
const props = defineProps<{
    carId: number;
    folderNo: string;
    reasons: string[];
}>();
const open = defineModel<boolean>('open', { required: true });
const emit = defineEmits<{ cancelled: [] }>();

const { t } = useI18n();
const reason = ref('');
const note = ref('');
const processing = ref(false);
const errors = ref<Record<string, string>>({});

watch(open, (value) => {
    if (value) {
        reason.value = '';
        note.value = '';
        errors.value = {};
    }
});

function confirm(): void {
    errors.value = {};
    processing.value = true;

    router.post(
        LifecycleController.cancel.url({ car: props.carId }),
        { reason: reason.value, note: note.value || null },
        {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => {
                open.value = false;
                emit('cancelled');
            },
            onError: (e) => (errors.value = e),
            onFinish: () => (processing.value = false),
        },
    );
}
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent data-test="cancel-dialog">
            <DialogHeader>
                <DialogTitle>{{
                    t('closing.cancelTitle', { folder: folderNo })
                }}</DialogTitle>
                <DialogDescription>{{
                    t('closing.cancelNote')
                }}</DialogDescription>
            </DialogHeader>

            <div class="flex flex-col gap-3">
                <div class="flex flex-col gap-[5px]">
                    <label
                        for="cancel-reason"
                        class="text-[12.5px] font-semibold text-ink-2"
                        >{{ t('closing.reason') }}</label
                    >
                    <select
                        id="cancel-reason"
                        v-model="reason"
                        class="h-9 w-full rounded-[9px] border bg-surface px-[11px] text-sm"
                        :class="errors.reason ? 'border-bad' : 'border-line-2'"
                    >
                        <option value="">{{ t('stageWork.choose') }}</option>
                        <option v-for="key in reasons" :key="key" :value="key">
                            {{ t(`closing.reasons.${key}`) }}
                        </option>
                    </select>
                </div>
                <div class="flex flex-col gap-[5px]">
                    <label
                        for="cancel-note"
                        class="text-[12.5px] font-semibold text-ink-2"
                        >{{ t('closing.note') }}</label
                    >
                    <textarea
                        id="cancel-note"
                        v-model="note"
                        rows="3"
                        maxlength="2000"
                        class="w-full rounded-[9px] border border-line-2 bg-surface px-[11px] py-2 text-sm"
                    />
                </div>
                <p class="text-[11.5px] text-ink-3">
                    {{ t('closing.cancelDocument') }}
                </p>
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
                    t('closing.keep')
                }}</Button>
                <Button
                    variant="destructive"
                    :disabled="processing || reason === ''"
                    data-test="confirm-cancel"
                    @click="confirm"
                >
                    <Spinner v-if="processing" />
                    <Ban v-else class="size-4" />
                    {{ t('closing.cancel') }}
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
