<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { useIntervalFn } from '@vueuse/core';
import { Hash, Send, User } from 'lucide-vue-next';
import { ref } from 'vue';
import { useI18n } from 'vue-i18n';
import MessagesController from '@/actions/App/Http/Controllers/MessagesController';
import PageHeader from '@/components/flow/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { team } from '@/routes';

defineOptions({ inheritAttrs: false });

/**
 * Team → Messages (PLAN.md 2.2): channels and direct messages. The open
 * conversation refreshes every 15 seconds.
 */
type Line = {
    id: number;
    userId: number | null;
    user: string | null;
    body: string;
    at: string;
};

const props = defineProps<{
    channels: { id: number; key: string }[];
    direct: { id: number; with: string | null }[];
    people: { id: number; name: string }[];
    active: { id: number; key: string | null; with: string | null } | null;
    messages: Line[];
}>();

const { t, locale } = useI18n();
const page = usePage();
const body = ref('');
const sending = ref(false);

useIntervalFn(() => router.reload({ only: ['messages', 'direct'] }), 15_000);

function send(): void {
    if (!props.active || body.value.trim() === '') {
        return;
    }

    sending.value = true;
    router.post(
        MessagesController.store.url({ channel: props.active.id }),
        { body: body.value },
        {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => (body.value = ''),
            onFinish: () => (sending.value = false),
        },
    );
}

const when = (iso: string) =>
    new Date(iso).toLocaleString(locale.value === 'ja' ? 'ja-JP' : 'en-GB', {
        day: 'numeric',
        month: 'short',
        hour: '2-digit',
        minute: '2-digit',
    });
</script>

<template>
    <Head :title="t('messages.title')" />

    <div class="flex flex-col gap-4 px-6 py-5 max-[620px]:px-4">
        <PageHeader
            :title="t('nav.team')"
            :description="t('messages.subtitle')"
        >
            <template #actions>
                <Button variant="secondary" as-child
                    ><Link :href="team()">{{
                        t('messages.people')
                    }}</Link></Button
                >
            </template>
        </PageHeader>

        <div class="grid grid-cols-[220px_1fr] gap-3 max-[820px]:grid-cols-1">
            <nav
                class="flex flex-col gap-1 rounded-2xl bg-surface p-3 text-[13px] shadow-card"
            >
                <p
                    class="px-2 text-[11px] font-semibold tracking-wide text-ink-3 uppercase"
                >
                    {{ t('messages.channels') }}
                </p>
                <Link
                    v-for="c in channels"
                    :key="c.id"
                    :href="MessagesController.index.url({ channel: c.id })"
                    class="flex items-center gap-1.5 rounded-lg px-2 py-1.5 hover:bg-surface-2"
                    :class="
                        active?.id === c.id
                            ? 'bg-navy-soft font-semibold text-navy'
                            : ''
                    "
                >
                    <Hash class="size-3.5" />{{ c.key }}
                </Link>
                <p
                    class="mt-2 px-2 text-[11px] font-semibold tracking-wide text-ink-3 uppercase"
                >
                    {{ t('messages.direct') }}
                </p>
                <Link
                    v-for="d in direct"
                    :key="d.id"
                    :href="MessagesController.index.url({ channel: d.id })"
                    class="flex items-center gap-1.5 rounded-lg px-2 py-1.5 hover:bg-surface-2"
                    :class="
                        active?.id === d.id
                            ? 'bg-navy-soft font-semibold text-navy'
                            : ''
                    "
                >
                    <User class="size-3.5" />{{ d.with }}
                </Link>
                <select
                    class="mt-1 h-8 rounded-md border border-line-2 bg-surface px-2 text-[12px]"
                    :aria-label="t('messages.newDirect')"
                    @change="
                        router.post(
                            MessagesController.direct.url({
                                person: Number(
                                    ($event.target as HTMLSelectElement).value,
                                ),
                            }),
                        )
                    "
                >
                    <option value="">{{ t('messages.newDirect') }}</option>
                    <option v-for="p in people" :key="p.id" :value="p.id">
                        {{ p.name }}
                    </option>
                </select>
            </nav>

            <section
                class="flex min-h-[420px] flex-col rounded-2xl bg-surface shadow-card"
            >
                <h2
                    class="border-b border-line px-4 py-2.5 text-[15px] font-[650]"
                >
                    <template v-if="active?.key"># {{ active.key }}</template>
                    <template v-else-if="active">{{ active.with }}</template>
                </h2>
                <div
                    class="flex flex-1 flex-col gap-2 overflow-auto px-4 py-3"
                    data-test="message-list"
                >
                    <p
                        v-if="messages.length === 0"
                        class="m-auto text-[13px] text-ink-2"
                    >
                        {{ t('messages.empty') }}
                    </p>
                    <div
                        v-for="m in messages"
                        :key="m.id"
                        class="max-w-[80%] rounded-xl px-3 py-2 text-[13px]"
                        :class="
                            m.userId === page.props.auth.user.id
                                ? 'self-end bg-navy-soft'
                                : 'bg-surface-2'
                        "
                    >
                        <div class="text-[11px] text-ink-3">
                            {{ m.user ?? t('activity.someone') }} ·
                            {{ when(m.at) }}
                        </div>
                        <p class="whitespace-pre-line">{{ m.body }}</p>
                    </div>
                </div>
                <form
                    v-if="active"
                    class="flex gap-2 border-t border-line p-3"
                    @submit.prevent="send"
                >
                    <Input
                        v-model="body"
                        maxlength="2000"
                        :placeholder="t('messages.write')"
                        :aria-label="t('messages.write')"
                        data-test="message-body"
                    />
                    <Button
                        type="submit"
                        :disabled="sending || body.trim() === ''"
                        :aria-label="t('chat.send')"
                        ><Send class="size-4"
                    /></Button>
                </form>
            </section>
        </div>
    </div>
</template>
