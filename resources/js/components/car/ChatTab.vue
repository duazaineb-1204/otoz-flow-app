<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import { Send, X } from 'lucide-vue-next';
import { ref } from 'vue';
import { useI18n } from 'vue-i18n';
import CommentController from '@/actions/App/Http/Controllers/CommentController';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useNewTask } from '@/composables/useNewTask';
import type { ChatData } from '@/lib/chat';
import { mentionParts, QUICK_QUESTIONS } from '@/lib/chat';

/**
 * Chat tab (design `chatTab()`): threads with replies, quick-question
 * chips, and a composer. "@Name" mentions a team member.
 */
const props = defineProps<{ carId: number; chat: ChatData }>();

const { t, locale } = useI18n();
const { openNewTask } = useNewTask();
const page = usePage();
const body = ref('');
const replyTo = ref<number | null>(null);
const sending = ref(false);
const error = ref<string | null>(null);

const me = () => page.props.auth.user.id;

function when(iso: string): string {
    return new Date(iso).toLocaleString(
        locale.value === 'ja' ? 'ja-JP' : 'en-GB',
        {
            day: 'numeric',
            month: 'short',
            hour: '2-digit',
            minute: '2-digit',
        },
    );
}

function quick(key: string): void {
    body.value = t(`chat.quick.${key}.text`);
    focus();
}

function focus(): void {
    (document.getElementById('chat-body') as HTMLInputElement | null)?.focus();
}

function send(): void {
    if (body.value.trim() === '') {
        return;
    }

    error.value = null;
    sending.value = true;

    router.post(
        CommentController.store.url({ car: props.carId }),
        { body: body.value, parent_id: replyTo.value },
        {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => {
                body.value = '';
                replyTo.value = null;
            },
            onError: (e) => (error.value = e.body ?? e.parent_id ?? null),
            onFinish: () => (sending.value = false),
        },
    );
}
</script>

<template>
    <section
        class="flex flex-col gap-3 rounded-2xl bg-surface px-4 py-3.5 shadow-card"
        data-test="chat-tab"
    >
        <div class="flex flex-wrap items-center gap-2">
            <h2 class="text-[15px] font-[650]">{{ t('chat.title') }}</h2>
            <span class="text-[11.5px] text-ink-3">{{ t('chat.hint') }}</span>
        </div>

        <div
            v-for="thread in chat.threads"
            :key="thread.id"
            class="flex flex-col gap-1.5"
            :data-test="`thread-${thread.id}`"
        >
            <div
                v-for="(line, index) in [thread, ...thread.replies]"
                :key="line.id"
                class="max-w-[88%] rounded-xl px-3 py-2 text-[13px]"
                :class="[
                    line.userId === me()
                        ? 'self-end bg-navy-soft'
                        : 'bg-surface-2',
                    index > 0 ? 'ml-6' : '',
                ]"
            >
                <div class="text-[11px] text-ink-3">
                    {{ line.user ?? t('activity.someone') }} ·
                    {{ when(line.at) }}
                </div>
                <p class="whitespace-pre-line">
                    <template
                        v-for="(part, i) in mentionParts(
                            line.body,
                            chat.people,
                        )"
                        :key="i"
                    >
                        <b v-if="part.mention" class="text-navy">{{
                            part.text
                        }}</b>
                        <template v-else>{{ part.text }}</template>
                    </template>
                </p>
            </div>
            <div class="flex gap-3 px-1.5 text-[12px]">
                <button
                    type="button"
                    class="font-semibold text-navy hover:underline"
                    :data-test="`reply-${thread.id}`"
                    @click="
                        replyTo = thread.id;
                        focus();
                    "
                >
                    {{ t('chat.reply') }}
                    <template v-if="thread.replies.length">
                        ·
                        {{
                            t(
                                'chat.replies',
                                { count: thread.replies.length },
                                thread.replies.length,
                            )
                        }}
                    </template>
                </button>
                <button
                    type="button"
                    class="font-semibold text-navy hover:underline"
                    :data-test="`task-from-${thread.id}`"
                    @click="
                        openNewTask({
                            carId,
                            title: thread.body.slice(0, 200),
                            description: thread.body,
                        })
                    "
                >
                    {{ t('chat.assignTask') }}
                </button>
            </div>
        </div>
        <p v-if="chat.threads.length === 0" class="text-[12.5px] text-ink-2">
            {{ t('chat.empty') }}
        </p>

        <div>
            <p class="mb-1.5 text-[12px] font-semibold text-ink-2">
                {{ t('chat.quickTitle') }}
            </p>
            <div class="flex flex-wrap gap-1.5">
                <button
                    v-for="key in QUICK_QUESTIONS"
                    :key="key"
                    type="button"
                    class="rounded-full border border-line-2 px-2.5 py-1 text-[12px] hover:border-navy"
                    @click="quick(key)"
                >
                    {{ t(`chat.quick.${key}.chip`) }}
                </button>
            </div>
        </div>

        <form class="flex items-center gap-2" @submit.prevent="send">
            <span
                v-if="replyTo"
                class="inline-flex items-center gap-1 rounded-full bg-navy-soft px-2 py-0.5 text-[11.5px] text-navy"
            >
                {{ t('chat.replying') }}
                <button
                    type="button"
                    :aria-label="t('chat.cancelReply')"
                    @click="replyTo = null"
                >
                    <X class="size-3" />
                </button>
            </span>
            <label for="chat-body" class="sr-only">{{ t('chat.write') }}</label>
            <Input
                id="chat-body"
                v-model="body"
                maxlength="2000"
                :placeholder="replyTo ? t('chat.writeReply') : t('chat.write')"
                data-test="chat-body"
            />
            <Button
                type="submit"
                :disabled="sending || body.trim() === ''"
                :aria-label="t('chat.send')"
                data-test="chat-send"
            >
                <Send class="size-4" />
            </Button>
        </form>
        <p v-if="error" role="alert" class="text-[12.5px] text-bad">
            {{ error }}
        </p>
    </section>
</template>
