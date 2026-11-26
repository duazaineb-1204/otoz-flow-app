<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { Send, Sparkles, ThumbsDown, ThumbsUp } from 'lucide-vue-next';
import { ref } from 'vue';
import { useI18n } from 'vue-i18n';
import CopilotController from '@/actions/App/Http/Controllers/CopilotController';
import PageHeader from '@/components/flow/PageHeader.vue';
import Pill from '@/components/flow/Pill.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useCarDrawer } from '@/composables/useCarDrawer';

defineOptions({ inheritAttrs: false });

/**
 * Copilot (PLAN.md 2.2): read-only, rule-based answers with the trail of
 * what was looked up. The conversation stays in this browser tab.
 */
type Answer = {
    key: string;
    params: Record<string, string | number | null>;
    trail: string[];
    carId: number | null;
};
type Turn = { question: string; answer: Answer | null; vote: boolean | null };

const props = defineProps<{ car: { id: number; folder_no: string } | null }>();

const { t } = useI18n();
const { openCar } = useCarDrawer();
const question = ref('');
const turns = ref<Turn[]>([]);
const busy = ref(false);

const chips = props.car ? ['carStatus'] : ['late', 'unpaid', 'stages', 'tasks'];

function xsrf(): string {
    const match = document.cookie.match(/XSRF-TOKEN=([^;]+)/);

    return match ? decodeURIComponent(match[1]) : '';
}

async function post<T>(url: string, body: object): Promise<T> {
    const response = await fetch(url, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            Accept: 'application/json',
            'X-XSRF-TOKEN': xsrf(),
        },
        body: JSON.stringify(body),
    });

    if (!response.ok) {
        throw new Error(String(response.status));
    }

    return response.json() as Promise<T>;
}

async function ask(text: string): Promise<void> {
    const q = text.trim();

    if (q === '' || busy.value) {
        return;
    }

    busy.value = true;
    question.value = '';
    const turn: Turn = { question: q, answer: null, vote: null };
    turns.value.push(turn);

    try {
        turn.answer = await post<Answer>(CopilotController.ask.url(), {
            question: q,
            car_id: props.car?.id ?? null,
        });
    } catch {
        turn.answer = { key: 'error', params: {}, trail: [], carId: null };
    } finally {
        busy.value = false;
        turns.value = [...turns.value];
    }
}

function params(answer: Answer): Record<string, string | number> {
    const out: Record<string, string | number> = {};

    for (const [k, v] of Object.entries(answer.params)) {
        out[k] = v ?? '—';
    }

    if (typeof answer.params.stage === 'string') {
        out.stage = t(`stages.${answer.params.stage}`);
    }

    if (typeof answer.params.lifecycle === 'string') {
        out.lifecycle = t(`copilot.lifecycle.${answer.params.lifecycle}`);
    }

    return out;
}

async function vote(turn: Turn, helpful: boolean): Promise<void> {
    if (!turn.answer || turn.vote !== null) {
        return;
    }

    turn.vote = helpful;
    turns.value = [...turns.value];
    await post(CopilotController.feedback.url(), {
        question: turn.question,
        answer: turn.answer.key,
        helpful,
    }).catch(() => undefined);
}
</script>

<template>
    <Head :title="t('nav.copilot')" />

    <div class="flex flex-col gap-4 px-6 py-5 max-[620px]:px-4">
        <PageHeader
            :title="t('nav.copilot')"
            :description="
                car
                    ? t('copilot.aboutCar', { folder: car.folder_no })
                    : t('copilot.subtitle')
            "
        >
            <template #actions>
                <Pill tone="ok">{{ t('copilot.pilot') }}</Pill>
                <Button
                    variant="secondary"
                    :disabled="turns.length === 0"
                    data-test="copilot-new-chat"
                    @click="turns = []"
                    >{{ t('copilot.newChat') }}</Button
                >
            </template>
        </PageHeader>

        <section
            class="flex min-h-[420px] flex-col rounded-2xl bg-surface shadow-card"
        >
            <div
                class="flex flex-1 flex-col gap-3 px-4 py-3"
                aria-live="polite"
                data-test="copilot-turns"
            >
                <div
                    v-if="turns.length === 0"
                    class="m-auto flex flex-col items-center gap-2 text-center text-[13px] text-ink-2"
                >
                    <Sparkles class="size-6 text-navy" />
                    <p>{{ t('copilot.intro') }}</p>
                </div>
                <template v-for="(turn, i) in turns" :key="i">
                    <p
                        class="max-w-[80%] self-end rounded-xl bg-navy-soft px-3 py-2 text-[13px]"
                    >
                        {{ turn.question }}
                    </p>
                    <div
                        class="max-w-[85%] rounded-xl bg-surface-2 px-3 py-2 text-[13px]"
                    >
                        <p v-if="!turn.answer" class="text-ink-3">
                            {{ t('copilot.thinking') }}
                        </p>
                        <template v-else>
                            <p>
                                {{
                                    t(
                                        `copilot.answers.${turn.answer.key}`,
                                        params(turn.answer),
                                    )
                                }}
                            </p>
                            <p
                                v-if="turn.answer.trail.length"
                                class="mt-1 text-[11px] text-ink-3"
                            >
                                {{ t('copilot.lookedUp') }}:
                                {{
                                    turn.answer.trail
                                        .map((s) => t(`copilot.trail.${s}`))
                                        .join(' → ')
                                }}
                            </p>
                            <div class="mt-1.5 flex items-center gap-1">
                                <Button
                                    v-if="turn.answer.carId"
                                    size="sm"
                                    variant="secondary"
                                    @click="openCar(turn.answer.carId)"
                                    >{{ t('copilot.openCar') }}</Button
                                >
                                <Button
                                    size="icon-sm"
                                    variant="ghost"
                                    :aria-label="t('copilot.helpful')"
                                    :aria-pressed="turn.vote === true"
                                    :disabled="turn.vote !== null"
                                    @click="vote(turn, true)"
                                    ><ThumbsUp class="size-3.5"
                                /></Button>
                                <Button
                                    size="icon-sm"
                                    variant="ghost"
                                    :aria-label="t('copilot.notHelpful')"
                                    :aria-pressed="turn.vote === false"
                                    :disabled="turn.vote !== null"
                                    @click="vote(turn, false)"
                                    ><ThumbsDown class="size-3.5"
                                /></Button>
                            </div>
                        </template>
                    </div>
                </template>
            </div>

            <div class="flex flex-wrap gap-1.5 border-t border-line px-3 pt-3">
                <Button
                    v-for="chip in chips"
                    :key="chip"
                    size="sm"
                    variant="secondary"
                    :disabled="busy"
                    @click="ask(t(`copilot.chips.${chip}`))"
                    >{{ t(`copilot.chips.${chip}`) }}</Button
                >
            </div>
            <form class="flex gap-2 p-3" @submit.prevent="ask(question)">
                <Input
                    v-model="question"
                    maxlength="500"
                    :placeholder="t('copilot.placeholder')"
                    :aria-label="t('copilot.placeholder')"
                />
                <Button
                    type="submit"
                    :disabled="busy || question.trim() === ''"
                    :aria-label="t('chat.send')"
                    ><Send class="size-4"
                /></Button>
            </form>
        </section>
        <p class="text-[11.5px] text-ink-3">{{ t('copilot.note') }}</p>
    </div>
</template>
