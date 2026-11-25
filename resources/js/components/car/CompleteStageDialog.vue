<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { ref } from 'vue';
import { useI18n } from 'vue-i18n';
import StageFieldController from '@/actions/App/Http/Controllers/StageFieldController';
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
import type { CarDetails } from '@/types';

/**
 * "Complete <Stage> for 26-xxx?" (design `complete` modal): where the car
 * goes next and what it skips, then Complete stage.
 */
const props = defineProps<{ car: CarDetails }>();
const open = defineModel<boolean>('open', { required: true });

const { t } = useI18n();
const processing = ref(false);
const error = ref<string | null>(null);

function confirm(): void {
    error.value = null;
    processing.value = true;

    router.post(
        StageFieldController.complete.url({
            car: props.car.id,
            stage: props.car.stage,
        }),
        {},
        {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => (open.value = false),
            onError: (errors) => (error.value = errors.stage ?? null),
            onFinish: () => (processing.value = false),
        },
    );
}
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent data-test="complete-dialog">
            <DialogHeader>
                <DialogTitle>
                    {{
                        t('complete.title', {
                            stage: t(`stages.${car.stage}`),
                            folder: car.folderNo,
                        })
                    }}
                </DialogTitle>
                <DialogDescription class="flex flex-col gap-1">
                    <span v-if="car.completion?.next">
                        {{
                            t('complete.movesTo', {
                                next: t(`stages.${car.completion.next}`),
                            })
                        }}
                    </span>
                    <span v-else>{{ t('complete.last') }}</span>
                    <span
                        v-if="car.completion?.skipped.length"
                        data-test="complete-skipping"
                    >
                        {{
                            t('complete.skipping', {
                                stages: car.completion.skipped
                                    .map((s) => t(`stages.${s}`))
                                    .join(', '),
                            })
                        }}
                    </span>
                </DialogDescription>
            </DialogHeader>

            <p
                class="rounded-xl bg-surface-2 px-3.5 py-2.5 text-[12.5px] text-ink-2"
            >
                {{ t('complete.reopenNote') }}
            </p>
            <p v-if="error" role="alert" class="text-[12.5px] text-bad">
                {{ error }}
            </p>

            <DialogFooter class="gap-2">
                <Button variant="secondary" @click="open = false">{{
                    t('complete.back')
                }}</Button>
                <Button
                    :disabled="processing"
                    data-test="confirm-complete"
                    @click="confirm"
                >
                    <Spinner v-if="processing" />
                    {{ t('complete.confirm') }}
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
