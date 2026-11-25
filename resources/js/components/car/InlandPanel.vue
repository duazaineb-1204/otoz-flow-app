<script setup lang="ts">
import type { RequestPayload } from '@inertiajs/core';
import { router } from '@inertiajs/vue3';
import { Car as CarIcon, Check, Clock, Send } from 'lucide-vue-next';
import { computed, reactive, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import InlandController from '@/actions/App/Http/Controllers/InlandController';
import Pill from '@/components/flow/Pill.vue';
import SegmentedControl from '@/components/flow/SegmentedControl.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import type { InlandMode, InlandPanelData } from '@/lib/inland';
import {
    canSendInland,
    inlandActions,
    inlandTone,
    japanToday,
} from '@/lib/inland';

/**
 * The Inland request (design `inlandPanel()`): status pill, a banner when
 * the company has not replied in 24 hours, who moves the car, and one
 * step at a time — send the request, record the reply (or choose another
 * company), then the car's arrival at the yard. Only while Inland is the
 * car's current step (`editable`).
 */
const props = defineProps<{
    carId: number;
    inland: InlandPanelData;
    editable: boolean;
}>();

const emit = defineEmits<{ another: [] }>();

const { t, locale } = useI18n();

const form = reactive({
    mode: props.inland.mode as InlandMode,
    companyId: props.inland.companyId,
    senderName: props.inland.senderName ?? '',
    receiverName: props.inland.receiverName ?? '',
});
const arrival = reactive({
    receivedAt: japanToday(),
    yardId: props.inland.yardId,
});
const processing = ref<string | null>(null);
const errors = ref<Record<string, string>>({});

watch(
    () => props.inland,
    (inland) => {
        form.mode = inland.mode;
        form.companyId = inland.companyId;
        form.senderName = inland.senderName ?? '';
        form.receiverName = inland.receiverName ?? '';
        arrival.yardId = inland.yardId;
    },
);

const actions = computed(() =>
    props.editable ? inlandActions(props.inland.status) : [],
);
const notSent = computed(() => props.inland.status === 'not_sent');
const chosenCompany = computed(
    () => props.inland.companies.find((c) => c.id === form.companyId)?.name,
);
const yardName = computed(
    () => props.inland.yards.find((y) => y.id === props.inland.yardId)?.name,
);
const modes = computed(() => [
    { value: 'same_company' as const, label: t('inland.mode.same_company') },
    {
        value: 'separate_parties' as const,
        label: t('inland.mode.separate_parties'),
    },
]);

function day(iso: string | null): string {
    return iso
        ? new Date(iso).toLocaleDateString(
              locale.value === 'ja' ? 'ja-JP' : 'en-GB',
              { timeZone: 'Asia/Tokyo', dateStyle: 'medium' },
          )
        : '';
}

function post(
    action: 'send' | 'reply' | 'arrival',
    data: RequestPayload,
): void {
    errors.value = {};
    processing.value = action;

    router.post(InlandController[action].url({ car: props.carId }), data, {
        preserveScroll: true,
        preserveState: true,
        onError: (e) => (errors.value = e),
        onFinish: () => (processing.value = null),
    });
}

function send(): void {
    post('send', {
        inland_company_id: form.companyId,
        party_mode: form.mode,
        sender_name: form.senderName || null,
        receiver_name: form.receiverName || null,
    });
}

const control =
    'h-9 w-full rounded-[9px] border border-line-2 bg-surface px-[11px] text-sm disabled:cursor-not-allowed disabled:opacity-60';
</script>

<template>
    <section
        class="flex flex-col gap-3 rounded-2xl bg-surface px-4 py-3.5 shadow-card"
        data-test="inland-panel"
    >
        <div class="flex items-center gap-2">
            <h2 class="text-[15px] font-[650]">{{ t('inland.title') }}</h2>
            <Pill
                class="ml-auto"
                :tone="inlandTone(inland.status, inland.overdue)"
                data-test="inland-status"
            >
                {{ t(`inland.panelStatus.${inland.status}`) }}
                <template
                    v-if="
                        inland.status === 'requested' &&
                        inland.hoursSinceRequest !== null
                    "
                >
                    ·
                    {{ t('inland.hours', { hours: inland.hoursSinceRequest }) }}
                </template>
            </Pill>
        </div>

        <div
            v-if="inland.overdue"
            role="alert"
            class="flex items-start gap-2.5 rounded-xl bg-warn-bg px-3.5 py-2.5 text-[12.5px]"
            data-test="inland-overdue"
        >
            <Clock class="mt-0.5 size-4 shrink-0 text-warn" />
            <div>
                <b>{{
                    t('inland.overdue', {
                        company: inland.company,
                        hours: inland.hoursSinceRequest,
                    })
                }}</b>
                {{ t('inland.overdueHint') }}
            </div>
        </div>

        <div class="flex flex-col gap-[5px]">
            <span class="text-[12.5px] font-semibold text-ink-2">{{
                t('inland.whoMoves')
            }}</span>
            <SegmentedControl
                v-if="editable && notSent"
                v-model="form.mode"
                :options="modes"
                :label="t('inland.whoMoves')"
                class="self-start"
            />
            <span v-else class="text-sm">{{
                t(`inland.mode.${inland.mode}`)
            }}</span>
            <span class="text-[11.5px] text-ink-3">{{
                t(`inland.modeHint.${form.mode}`)
            }}</span>
        </div>

        <!-- Not sent: choose the company (and the two parties). -->
        <div
            v-if="actions.includes('send')"
            class="grid grid-cols-2 gap-x-4 gap-y-3 max-[820px]:grid-cols-1"
        >
            <div class="flex flex-col gap-[5px]">
                <label
                    for="inland-company"
                    class="text-[12.5px] font-semibold text-ink-2"
                    >{{ t('req.inland.company_id') }}</label
                >
                <select
                    id="inland-company"
                    v-model="form.companyId"
                    :class="control"
                >
                    <option :value="null">{{ t('stageWork.choose') }}</option>
                    <option
                        v-for="company in inland.companies"
                        :key="company.id"
                        :value="company.id"
                    >
                        {{ company.name }}
                    </option>
                </select>
                <p v-if="errors.inland_company_id" class="text-[12px] text-bad">
                    {{ errors.inland_company_id }}
                </p>
            </div>
            <template v-if="form.mode === 'separate_parties'">
                <div class="flex flex-col gap-[5px]">
                    <label
                        for="inland-sender"
                        class="text-[12.5px] font-semibold text-ink-2"
                        >{{ t('req.inland.sender_name') }}</label
                    >
                    <Input id="inland-sender" v-model="form.senderName" />
                    <p v-if="errors.sender_name" class="text-[12px] text-bad">
                        {{ errors.sender_name }}
                    </p>
                </div>
                <div class="flex flex-col gap-[5px]">
                    <label
                        for="inland-receiver"
                        class="text-[12.5px] font-semibold text-ink-2"
                        >{{ t('req.inland.receiver_name') }}</label
                    >
                    <Input id="inland-receiver" v-model="form.receiverName" />
                    <p v-if="errors.receiver_name" class="text-[12px] text-bad">
                        {{ errors.receiver_name }}
                    </p>
                </div>
            </template>
        </div>

        <!-- Sent: who to, when, and the reply deadline. -->
        <dl
            v-if="!notSent"
            class="grid grid-cols-2 gap-x-4 gap-y-2 text-[12.5px] max-[820px]:grid-cols-1"
            data-test="inland-request"
        >
            <div>
                <dt class="font-semibold text-ink-2">
                    {{ t('req.inland.company_id') }}
                </dt>
                <dd>{{ inland.company }}</dd>
            </div>
            <div>
                <dt class="font-semibold text-ink-2">
                    {{ t('req.inland.requested_at') }}
                </dt>
                <dd>
                    {{ day(inland.requestedAt) }}
                    <span
                        v-if="inland.status === 'requested'"
                        class="text-ink-3"
                    >
                        ·
                        {{
                            t('inland.replyDue', {
                                due: day(inland.replyDueAt),
                            })
                        }}
                    </span>
                </dd>
            </div>
            <template v-if="inland.mode === 'separate_parties'">
                <div>
                    <dt class="font-semibold text-ink-2">
                        {{ t('req.inland.sender_name') }}
                    </dt>
                    <dd>{{ inland.senderName }}</dd>
                </div>
                <div>
                    <dt class="font-semibold text-ink-2">
                        {{ t('req.inland.receiver_name') }}
                    </dt>
                    <dd>{{ inland.receiverName }}</dd>
                </div>
            </template>
            <div v-if="inland.status === 'received'">
                <dt class="font-semibold text-ink-2">
                    {{ t('req.inland.receiver_at') }}
                </dt>
                <dd>
                    {{ day(inland.receivedAt) }}
                    <template v-if="yardName">· {{ yardName }}</template>
                </dd>
            </div>
        </dl>

        <!-- Approved: when and where the car arrived. -->
        <div
            v-if="actions.includes('arrival')"
            class="grid grid-cols-2 gap-x-4 gap-y-3 max-[820px]:grid-cols-1"
        >
            <div class="flex flex-col gap-[5px]">
                <label
                    for="inland-received"
                    class="text-[12.5px] font-semibold text-ink-2"
                    >{{ t('req.inland.receiver_at') }}</label
                >
                <Input
                    id="inland-received"
                    v-model="arrival.receivedAt"
                    type="date"
                    :max="japanToday()"
                />
                <p v-if="errors.received_at" class="text-[12px] text-bad">
                    {{ errors.received_at }}
                </p>
            </div>
            <div class="flex flex-col gap-[5px]">
                <label
                    for="inland-yard"
                    class="text-[12.5px] font-semibold text-ink-2"
                    >{{ t('req.car.yard_id') }}</label
                >
                <select
                    id="inland-yard"
                    v-model="arrival.yardId"
                    :class="control"
                >
                    <option :value="null">{{ t('stageWork.choose') }}</option>
                    <option
                        v-for="yard in inland.yards"
                        :key="yard.id"
                        :value="yard.id"
                    >
                        {{ yard.name }}
                    </option>
                </select>
                <p v-if="errors.yard_id" class="text-[12px] text-bad">
                    {{ errors.yard_id }}
                </p>
            </div>
        </div>

        <p v-if="errors.inland" role="alert" class="text-[12.5px] text-bad">
            {{ errors.inland }}
        </p>

        <div v-if="actions.length" class="flex flex-wrap gap-2">
            <Button
                v-if="actions.includes('send')"
                :disabled="processing !== null || !canSendInland(form)"
                data-test="inland-send"
                @click="send"
            >
                <Spinner v-if="processing === 'send'" />
                <Send v-else class="size-[15px]" />
                {{
                    chosenCompany
                        ? t('inland.sendTo', { company: chosenCompany })
                        : t('inland.send')
                }}
            </Button>
            <Button
                v-if="actions.includes('reply')"
                :disabled="processing !== null"
                data-test="inland-reply"
                @click="post('reply', {})"
            >
                <Spinner v-if="processing === 'reply'" />
                <Check v-else class="size-[15px]" />
                {{ t('inland.recordReply') }}
            </Button>
            <Button
                v-if="actions.includes('another')"
                variant="secondary"
                :disabled="processing !== null"
                data-test="inland-another"
                @click="emit('another')"
            >
                {{ t('inland.another') }}
            </Button>
            <Button
                v-if="actions.includes('arrival')"
                :disabled="
                    processing !== null ||
                    arrival.yardId === null ||
                    !arrival.receivedAt
                "
                data-test="inland-arrival"
                @click="
                    post('arrival', {
                        received_at: arrival.receivedAt,
                        yard_id: arrival.yardId,
                    })
                "
            >
                <Spinner v-if="processing === 'arrival'" />
                <CarIcon v-else class="size-[15px]" />
                {{ t('inland.arrived') }}
            </Button>
        </div>
    </section>
</template>
