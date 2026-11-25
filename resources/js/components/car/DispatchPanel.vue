<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { Check, Plus } from 'lucide-vue-next';
import { ref } from 'vue';
import { useI18n } from 'vue-i18n';
import DispatchController from '@/actions/App/Http/Controllers/DispatchController';
import Pill from '@/components/flow/Pill.vue';
import { Button } from '@/components/ui/button';
import type { DispatchData } from '@/lib/dispatch';
import { receiptTone } from '@/lib/dispatch';

/**
 * Dispatch records (design `dispatchPanel()`): each sending of papers
 * with its receipt, the papers this car still has to send, and "Record
 * dispatch" while Docs Dispatch is the current step. Receipt can be
 * answered as long as the car is active.
 */
const props = defineProps<{
    carId: number;
    dispatch: DispatchData;
    editable: boolean;
    active: boolean;
}>();

const emit = defineEmits<{ record: [] }>();

const { t } = useI18n();
const processing = ref<string | null>(null);

function receipt(id: number, received: boolean): void {
    processing.value = `${id}-${received}`;

    router.post(
        DispatchController.receipt.url({ car: props.carId, dispatch: id }),
        { received },
        {
            preserveScroll: true,
            preserveState: true,
            onFinish: () => (processing.value = null),
        },
    );
}

const docs = (documents: string[]) =>
    documents
        .map((doc) => t(`dispatch.documents.${doc}`))
        .join(t('dispatch.separator'));
</script>

<template>
    <section
        class="flex flex-col gap-3 rounded-2xl bg-surface px-4 py-3.5 shadow-card"
        data-test="dispatch-panel"
    >
        <div class="flex items-center gap-2">
            <h2 class="text-[15px] font-[650]">{{ t('dispatch.title') }}</h2>
            <Button
                v-if="editable"
                size="sm"
                class="ml-auto"
                data-test="record-dispatch"
                @click="emit('record')"
            >
                <Plus class="size-[14px]" />{{ t('dispatch.record') }}
            </Button>
        </div>

        <!-- The papers this car must send. -->
        <div class="flex flex-wrap gap-1.5" data-test="dispatch-required">
            <Pill
                v-for="(sent, doc) in dispatch.required"
                :key="doc"
                :tone="sent ? 'ok' : 'neutral'"
            >
                <Check v-if="sent" class="size-3" />{{
                    t(`dispatch.documents.${doc}`)
                }}
            </Pill>
        </div>

        <div v-if="dispatch.records.length" class="overflow-x-auto">
            <table class="w-full text-[12.5px]">
                <thead class="text-left text-ink-3">
                    <tr>
                        <th class="py-1 font-semibold">
                            {{ t('dispatch.col.documents') }}
                        </th>
                        <th class="py-1 font-semibold">
                            {{ t('dispatch.col.method') }}
                        </th>
                        <th class="py-1 font-semibold">
                            {{ t('dispatch.col.tracking') }}
                        </th>
                        <th class="py-1 font-semibold">
                            {{ t('dispatch.col.date') }}
                        </th>
                        <th class="py-1 font-semibold">
                            {{ t('dispatch.col.receipt') }}
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="record in dispatch.records"
                        :key="record.id"
                        class="border-t border-line align-top"
                        :data-test="`dispatch-${record.id}`"
                    >
                        <td class="py-1.5 pr-3">
                            {{ docs(record.documents) }}
                            <div
                                v-if="record.sentTo"
                                class="text-[11.5px] text-ink-3"
                            >
                                → {{ record.sentTo }}
                            </div>
                        </td>
                        <td class="py-1.5 pr-3">
                            {{ t(`dispatch.methods.${record.method}`) }}
                        </td>
                        <td class="py-1.5 pr-3 font-mono text-[12px]">
                            {{ record.trackingNo ?? '—' }}
                        </td>
                        <td class="py-1.5 pr-3 whitespace-nowrap">
                            {{ record.dispatchedOn }}
                        </td>
                        <td class="py-1.5">
                            <div
                                v-if="record.receipt !== 'received' && active"
                                role="group"
                                :aria-label="t('dispatch.col.receipt')"
                                class="inline-flex rounded-[9px] border border-line bg-surface-2 p-0.5"
                            >
                                <button
                                    v-for="answer in [true, false]"
                                    :key="String(answer)"
                                    type="button"
                                    :aria-pressed="
                                        !answer &&
                                        record.receipt === 'not_received'
                                    "
                                    :disabled="processing !== null"
                                    class="rounded-[7px] px-2.5 py-1 text-[12px] font-[550] whitespace-nowrap text-ink-2 hover:text-ink aria-pressed:bg-surface aria-pressed:text-bad aria-pressed:shadow-card"
                                    :data-test="`receipt-${record.id}-${answer}`"
                                    @click="receipt(record.id, answer)"
                                >
                                    {{
                                        t(
                                            answer
                                                ? 'dispatch.receipt.received'
                                                : 'dispatch.receipt.not_received',
                                        )
                                    }}
                                </button>
                            </div>
                            <Pill v-else :tone="receiptTone(record.receipt)">{{
                                t(`dispatch.receipt.${record.receipt}`)
                            }}</Pill>
                            <div
                                v-if="
                                    record.receipt !== 'received' &&
                                    record.expectedBy
                                "
                                class="mt-0.5 text-[11px] text-ink-3"
                            >
                                {{
                                    t('dispatch.askOn', {
                                        date: record.expectedBy,
                                    })
                                }}
                            </div>
                        </td>
                    </tr>
                </tbody>
            </table>
            <p class="mt-2 text-[11.5px] text-ink-3">
                {{
                    dispatch.delivered
                        ? t('dispatch.delivered')
                        : t('dispatch.receiptNote')
                }}
            </p>
        </div>
        <p v-else class="text-[12.5px] text-ink-2">
            {{ t('dispatch.empty') }}
        </p>
    </section>
</template>
