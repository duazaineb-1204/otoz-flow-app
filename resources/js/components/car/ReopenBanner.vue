<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { Clock } from 'lucide-vue-next';
import { ref } from 'vue';
import { useI18n } from 'vue-i18n';
import ReopenController from '@/actions/App/Http/Controllers/ReopenController';
import { Button } from '@/components/ui/button';
import type { ReopenInfo } from '@/lib/closing';

/**
 * A reopen request waiting for an admin; admins approve or refuse (with a
 * reason) right here.
 */
const props = defineProps<{ reopen: ReopenInfo }>();

const { t } = useI18n();
const refusing = ref(false);
const refusal = ref('');

function decide(approve: boolean): void {
    if (!props.reopen.pending) {
        return;
    }

    router.post(
        ReopenController.decide.url({ reopenRequest: props.reopen.pending.id }),
        { approve, refusal_reason: approve ? null : refusal.value },
        {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => (refusing.value = false),
        },
    );
}
</script>

<template>
    <div
        v-if="reopen.pending"
        class="flex flex-col gap-2 rounded-xl bg-info-bg px-3.5 py-2.5 text-[12.5px]"
        data-test="reopen-pending"
    >
        <div class="flex items-start gap-2.5">
            <Clock class="mt-0.5 size-4 shrink-0 text-info" />
            <div>
                <b>{{
                    t('reopen.pending', {
                        stage: t(`stages.${reopen.pending.stage}`),
                        user: reopen.pending.by ?? t('activity.someone'),
                    })
                }}</b>
                {{ reopen.pending.reason }}
            </div>
        </div>
        <div
            v-if="reopen.canDecide"
            class="flex flex-wrap items-center gap-2 pl-6"
        >
            <template v-if="refusing">
                <input
                    v-model="refusal"
                    class="h-8 min-w-0 flex-1 rounded-md border border-line-2 bg-surface px-2 text-sm"
                    :placeholder="t('reopen.refusalHint')"
                    :aria-label="t('reopen.refusalHint')"
                />
                <Button
                    size="sm"
                    variant="destructive"
                    :disabled="!refusal.trim()"
                    @click="decide(false)"
                    >{{ t('reopen.refuse') }}</Button
                >
                <Button size="sm" variant="ghost" @click="refusing = false">{{
                    t('inland.cancel')
                }}</Button>
            </template>
            <template v-else>
                <Button
                    size="sm"
                    data-test="reopen-approve"
                    @click="decide(true)"
                    >{{ t('reopen.approve') }}</Button
                >
                <Button
                    size="sm"
                    variant="secondary"
                    @click="refusing = true"
                    >{{ t('reopen.refuse') }}</Button
                >
            </template>
        </div>
    </div>
</template>
