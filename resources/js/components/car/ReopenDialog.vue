<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import ReopenController from '@/actions/App/Http/Controllers/ReopenController';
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
 * "Ask to reopen <Stage>" (design `reopen` modal): what needs fixing goes
 * to an admin, who approves or refuses.
 */
const props = defineProps<{ carId: number; stage: string }>();
const open = defineModel<boolean>('open', { required: true });

const { t } = useI18n();
const reason = ref('');
const processing = ref(false);
const error = ref<string | null>(null);

watch(open, (value) => {
    if (value) {
        reason.value = '';
        error.value = null;
    }
});

function send(): void {
    processing.value = true;
    router.post(
        ReopenController.store.url({ car: props.carId }),
        { stage: props.stage, reason: reason.value },
        {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => (open.value = false),
            onError: (e) => (error.value = e.reason ?? e.stage ?? null),
            onFinish: () => (processing.value = false),
        },
    );
}
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent data-test="reopen-dialog">
            <DialogHeader>
                <DialogTitle>{{
                    t('reopen.title', { stage: t(`stages.${stage}`) })
                }}</DialogTitle>
                <DialogDescription>{{ t('reopen.note') }}</DialogDescription>
            </DialogHeader>
            <label
                for="reopen-reason"
                class="text-[12.5px] font-semibold text-ink-2"
                >{{ t('reopen.reason') }}</label
            >
            <textarea
                id="reopen-reason"
                v-model="reason"
                rows="3"
                maxlength="2000"
                :placeholder="t('reopen.reasonHint')"
                class="w-full rounded-[9px] border border-line-2 bg-surface px-[11px] py-2 text-sm"
            />
            <ol class="list-decimal pl-5 text-[12px] text-ink-2">
                <li>{{ t('reopen.steps.send') }}</li>
                <li>{{ t('reopen.steps.decide') }}</li>
                <li>{{ t('reopen.steps.reopen') }}</li>
            </ol>
            <p v-if="error" role="alert" class="text-[12.5px] text-bad">
                {{ error }}
            </p>
            <DialogFooter class="gap-2">
                <Button variant="secondary" @click="open = false">{{
                    t('inland.cancel')
                }}</Button>
                <Button
                    :disabled="processing || reason.trim().length < 5"
                    data-test="reopen-send"
                    @click="send"
                >
                    <Spinner v-if="processing" />{{ t('reopen.send') }}
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
