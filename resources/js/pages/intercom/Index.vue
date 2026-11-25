<script setup lang="ts">
import { Head, router, usePage } from '@inertiajs/vue3';
import { ChevronDown, Clock, Plus } from 'lucide-vue-next';
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import TaskController from '@/actions/App/Http/Controllers/TaskController';
import Chip from '@/components/flow/Chip.vue';
import PageHeader from '@/components/flow/PageHeader.vue';
import Pill from '@/components/flow/Pill.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { useCarDrawer } from '@/composables/useCarDrawer';
import { useNewTask } from '@/composables/useNewTask';
import { japanToday } from '@/lib/inland';
import type { TaskRow, TaskTab } from '@/lib/tasks';
import { dailyBrief, daysUntil, myPart, tasksFor } from '@/lib/tasks';

defineOptions({ inheritAttrs: false });

/**
 * Intercom (design `intercom()`): tasks between the offices, each usually
 * tied to a car. To-do, Assigned by me, All open, Completed; rows open to
 * show details and the actions the viewer may take.
 */
const props = defineProps<{ tasks: TaskRow[] }>();

const { t } = useI18n();
const page = usePage();
const { openCar } = useCarDrawer();
const { openNewTask } = useNewTask();

const me = computed(() => page.props.auth.user.id as number);
const today = japanToday();
const tab = ref<TaskTab>('todo');
const openId = ref<number | null>(null);
const completing = ref<TaskRow | null>(null);
const remark = ref('');
// Today's Daily brief link opens it here (?brief=1).
const briefOpen = ref(new URLSearchParams(window.location.search).has('brief'));

const tabs: TaskTab[] = ['todo', 'mine', 'all', 'done'];
const list = computed(() => tasksFor(props.tasks, tab.value, me.value));
const brief = computed(() => dailyBrief(props.tasks, me.value, today));

function due(task: TaskRow): {
    tone: 'ok' | 'bad' | 'warn' | 'neutral';
    text: string;
} {
    if (task.status === 'completed') {
        return { tone: 'ok', text: t('tasks.completed') };
    }

    const days = daysUntil(task.dueOn, today);

    return days < 0
        ? { tone: 'bad', text: t('tasks.overdue', { days: -days }) }
        : days === 0
          ? { tone: 'warn', text: t('tasks.dueToday') }
          : { tone: 'neutral', text: t('tasks.inDays', { days }) };
}

const post = (url: string, data = {}) =>
    router.post(url, data, { preserveScroll: true, preserveState: true });

function complete(): void {
    if (!completing.value) {
        return;
    }

    router.post(
        TaskController.complete.url({ task: completing.value.id }),
        { note: remark.value || null },
        {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => {
                completing.value = null;
                remark.value = '';
            },
        },
    );
}
</script>

<template>
    <Head :title="t('nav.intercom')" />

    <div class="flex flex-col gap-4 px-6 py-5 max-[620px]:px-4">
        <PageHeader
            :title="t('nav.intercom')"
            :description="t('tasks.subtitle')"
        >
            <template #actions>
                <Button
                    variant="secondary"
                    data-test="daily-brief"
                    @click="briefOpen = true"
                >
                    <Clock class="size-4" />{{ t('tasks.brief') }}
                </Button>
                <Button data-test="new-task" @click="openNewTask()">
                    <Plus class="size-4" />{{ t('tasks.new') }}
                </Button>
            </template>
        </PageHeader>

        <div role="tablist" class="flex flex-wrap gap-1.5">
            <Chip
                v-for="key in tabs"
                :key="key"
                role="tab"
                :aria-selected="tab === key"
                :pressed="tab === key"
                :count="tasksFor(tasks, key, me).length"
                @click="tab = key"
            >
                {{ t(`tasks.tabs.${key}`) }}
            </Chip>
        </div>

        <section class="rounded-2xl bg-surface shadow-card">
            <p
                v-if="list.length === 0"
                class="px-4 py-8 text-center text-[13px] text-ink-2"
            >
                {{ t('tasks.empty') }}
            </p>
            <ul>
                <li
                    v-for="task in list"
                    :key="task.id"
                    class="flex flex-col gap-2 border-t border-line px-4 py-3 first:border-t-0"
                    :data-test="`task-${task.id}`"
                >
                    <div class="flex items-start gap-3">
                        <Pill tone="navy">{{
                            t(`tasks.types.${task.type}`)
                        }}</Pill>
                        <div class="min-w-0 flex-1">
                            <div class="font-semibold">{{ task.title }}</div>
                            <div class="text-[12px] text-ink-2">
                                <span class="font-mono">{{ task.number }}</span>
                                <template v-if="task.car">
                                    ·
                                    <button
                                        type="button"
                                        class="font-mono text-navy hover:underline"
                                        @click="openCar(task.car.id)"
                                    >
                                        {{ task.car.folderNo }}
                                    </button>
                                    {{ task.car.title }}
                                </template>
                                · {{ task.createdBy?.name }} →
                                {{
                                    task.assignees.map((a) => a.name).join(', ')
                                }}
                            </div>
                        </div>
                        <Pill :tone="due(task).tone">{{ due(task).text }}</Pill>
                        <Pill
                            v-if="
                                myPart(task, me)?.status === 'received' &&
                                task.status === 'open'
                            "
                            tone="info"
                        >
                            {{ t('tasks.received') }}
                        </Pill>
                        <button
                            type="button"
                            class="grid size-7 place-items-center rounded-md text-ink-2 hover:bg-surface-2"
                            :aria-expanded="openId === task.id"
                            :aria-label="
                                openId === task.id
                                    ? t('tasks.collapse')
                                    : t('tasks.expand')
                            "
                            @click="
                                openId = openId === task.id ? null : task.id
                            "
                        >
                            <ChevronDown
                                class="size-4 transition-transform"
                                :class="openId === task.id ? 'rotate-180' : ''"
                            />
                        </button>
                    </div>

                    <div
                        v-if="openId === task.id"
                        class="flex flex-col gap-2 pl-1 text-[12.5px]"
                    >
                        <p
                            v-if="task.description"
                            class="whitespace-pre-line text-ink-2"
                        >
                            {{ task.description }}
                        </p>
                        <p class="text-[11.5px] text-ink-3">
                            {{ t(`tasks.rule.${task.rule}`) }} ·
                            {{ t('tasks.dueOn', { date: task.dueOn }) }}
                            <template v-if="task.requiredDocument">
                                ·
                                {{
                                    t('tasks.completesWith', {
                                        document: t(
                                            `docs.${task.requiredDocument}`,
                                        ),
                                    })
                                }}
                            </template>
                        </p>
                        <ul class="text-[11.5px] text-ink-2">
                            <li v-for="a in task.assignees" :key="a.userId">
                                {{ a.name }}: {{ t(`tasks.part.${a.status}`)
                                }}<template v-if="a.note">
                                    · “{{ a.note }}”</template
                                >
                            </li>
                        </ul>
                        <div class="flex flex-wrap gap-1.5">
                            <Button
                                v-if="
                                    task.status === 'open' &&
                                    myPart(task, me)?.status === 'pending'
                                "
                                size="sm"
                                variant="secondary"
                                @click="
                                    post(
                                        TaskController.receive.url({
                                            task: task.id,
                                        }),
                                    )
                                "
                                >{{ t('tasks.markReceived') }}</Button
                            >
                            <Button
                                v-if="
                                    task.status === 'open' &&
                                    myPart(task, me)?.status === 'received'
                                "
                                size="sm"
                                @click="completing = task"
                                >{{ t('tasks.complete') }}</Button
                            >
                            <Button
                                v-if="task.car"
                                size="sm"
                                variant="secondary"
                                @click="openCar(task.car.id)"
                                >{{ t('tasks.openCar') }}</Button
                            >
                            <Button
                                v-if="
                                    task.createdBy?.id === me &&
                                    task.status === 'open'
                                "
                                size="sm"
                                variant="destructive"
                                @click="
                                    router.delete(
                                        TaskController.destroy.url({
                                            task: task.id,
                                        }),
                                        { preserveScroll: true },
                                    )
                                "
                                >{{ t('tasks.delete') }}</Button
                            >
                        </div>
                    </div>
                </li>
            </ul>
        </section>
    </div>

    <!-- Complete task -->
    <Dialog
        :open="completing !== null"
        @update:open="(v) => !v && (completing = null)"
    >
        <DialogContent>
            <DialogHeader>
                <DialogTitle>{{ t('tasks.completeTitle') }}</DialogTitle>
                <DialogDescription>{{ completing?.title }}</DialogDescription>
            </DialogHeader>
            <label
                for="task-remark"
                class="text-[12.5px] font-semibold text-ink-2"
                >{{ t('tasks.remark') }}</label
            >
            <textarea
                id="task-remark"
                v-model="remark"
                rows="3"
                maxlength="2000"
                :placeholder="t('tasks.remarkHint')"
                class="w-full rounded-[9px] border border-line-2 bg-surface px-[11px] py-2 text-sm"
            />
            <DialogFooter class="gap-2">
                <Button variant="secondary" @click="completing = null">{{
                    t('inland.cancel')
                }}</Button>
                <Button data-test="task-complete" @click="complete">{{
                    t('tasks.completeTitle')
                }}</Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>

    <!-- Daily brief -->
    <Dialog v-model:open="briefOpen">
        <DialogContent data-test="brief-dialog">
            <DialogHeader>
                <DialogTitle>{{ t('tasks.briefTitle') }}</DialogTitle>
                <DialogDescription>{{
                    t('tasks.briefDone', {
                        done: brief.done,
                        total: brief.total,
                        percent: brief.percent,
                    })
                }}</DialogDescription>
            </DialogHeader>
            <div class="flex flex-col gap-3 text-[12.5px]">
                <template
                    v-for="section in [
                        'overdue',
                        'today',
                        'fresh',
                        'upcoming',
                    ] as const"
                    :key="section"
                >
                    <div v-if="brief[section].length">
                        <p class="mb-1 font-semibold">
                            {{ t(`tasks.briefSection.${section}`) }}
                            <Pill
                                :tone="
                                    section === 'overdue'
                                        ? 'bad'
                                        : section === 'today'
                                          ? 'warn'
                                          : 'info'
                                "
                                >{{ brief[section].length }}</Pill
                            >
                        </p>
                        <ul class="flex flex-col gap-1">
                            <li v-for="task in brief[section]" :key="task.id">
                                {{ task.title }}
                                <span
                                    v-if="task.car"
                                    class="font-mono text-ink-3"
                                    >· {{ task.car.folderNo }}</span
                                >
                            </li>
                        </ul>
                    </div>
                </template>
                <p v-if="brief.total === 0" class="text-ink-2">
                    {{ t('tasks.briefEmpty') }}
                </p>
            </div>
            <DialogFooter>
                <Button variant="secondary" @click="briefOpen = false">{{
                    t('documents.close')
                }}</Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
