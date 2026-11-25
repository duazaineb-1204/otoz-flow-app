<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { Send } from 'lucide-vue-next';
import { computed, reactive, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import TaskController from '@/actions/App/Http/Controllers/TaskController';
import SegmentedControl from '@/components/flow/SegmentedControl.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { useNewTask } from '@/composables/useNewTask';
import { japanToday } from '@/lib/inland';

/**
 * "New task" (design `newtask` modal, PLAN.md 4.7): title, car, one or
 * more assignees, done when any / every assignee completes, type (a
 * document task names the document whose upload completes it), deadline,
 * details.
 */
type Options = {
    people: { id: number; name: string }[];
    cars: { id: number; label: string }[];
    types: string[];
    documents: string[];
};

const { t } = useI18n();
const { draft, closeNewTask } = useNewTask();

const options = ref<Options | null>(null);
const form = reactive({
    title: '',
    carId: null as number | null,
    assignees: [] as number[],
    rule: 'any' as 'any' | 'every',
    type: 'call',
    document: '',
    dueOn: '',
    description: '',
});
const processing = ref(false);
const errors = ref<Record<string, string>>({});

const open = computed({
    get: () => draft.value !== null,
    set: (value: boolean) => {
        if (!value) {
            closeNewTask();
        }
    },
});

/** Deadline presets from the design: today, tomorrow, in 3 days, in a week. */
function inDays(days: number): string {
    const date = new Date(`${japanToday()}T00:00:00Z`);
    date.setUTCDate(date.getUTCDate() + days);

    return date.toISOString().slice(0, 10);
}

watch(draft, async (value) => {
    if (!value) {
        return;
    }

    errors.value = {};
    Object.assign(form, {
        title: value.title ?? '',
        carId: value.carId ?? null,
        assignees: value.assignees ?? [],
        rule: 'any',
        type: 'call',
        document: '',
        dueOn: inDays(1),
        description: value.description ?? '',
    });

    if (options.value === null) {
        const response = await fetch(TaskController.options.url(), {
            headers: { Accept: 'application/json' },
        });
        options.value = await response.json();
    }
});

function save(): void {
    errors.value = {};
    processing.value = true;

    router.post(
        TaskController.store.url(),
        {
            title: form.title,
            car_id: form.carId,
            assignees: form.assignees,
            completion_rule: form.rule,
            type: form.type,
            required_document_type:
                form.type === 'document' && form.document
                    ? form.document
                    : null,
            due_on: form.dueOn,
            description: form.description || null,
        },
        {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => closeNewTask(),
            onError: (e) => (errors.value = e),
            onFinish: () => (processing.value = false),
        },
    );
}

const field = 'flex flex-col gap-[5px]';
const label = 'text-[12.5px] font-semibold text-ink-2';
const control =
    'h-9 w-full rounded-[9px] border border-line-2 bg-surface px-[11px] text-sm';
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent class="sm:max-w-xl" data-test="new-task-dialog">
            <DialogHeader>
                <DialogTitle>{{ t('tasks.new') }}</DialogTitle>
                <DialogDescription>{{ t('tasks.newNote') }}</DialogDescription>
            </DialogHeader>

            <div v-if="options" class="flex flex-col gap-3">
                <div :class="field">
                    <label for="task-title" :class="label">{{
                        t('tasks.title')
                    }}</label>
                    <Input
                        id="task-title"
                        v-model="form.title"
                        maxlength="200"
                        :placeholder="t('tasks.titleHint')"
                    />
                </div>
                <div class="grid grid-cols-2 gap-3 max-[620px]:grid-cols-1">
                    <div :class="field">
                        <label for="task-car" :class="label">{{
                            t('tasks.car')
                        }}</label>
                        <select
                            id="task-car"
                            v-model="form.carId"
                            :class="control"
                        >
                            <option :value="null">
                                {{ t('tasks.noCar') }}
                            </option>
                            <option
                                v-for="car in options.cars"
                                :key="car.id"
                                :value="car.id"
                            >
                                {{ car.label }}
                            </option>
                        </select>
                    </div>
                    <div :class="field">
                        <label for="task-type" :class="label">{{
                            t('tasks.type')
                        }}</label>
                        <select
                            id="task-type"
                            v-model="form.type"
                            :class="control"
                        >
                            <option
                                v-for="type in options.types"
                                :key="type"
                                :value="type"
                            >
                                {{ t(`tasks.types.${type}`) }}
                            </option>
                        </select>
                    </div>
                    <div v-if="form.type === 'document'" :class="field">
                        <label for="task-document" :class="label">{{
                            t('tasks.document')
                        }}</label>
                        <select
                            id="task-document"
                            v-model="form.document"
                            :class="control"
                        >
                            <option value="">
                                {{ t('stageWork.choose') }}
                            </option>
                            <option
                                v-for="doc in options.documents"
                                :key="doc"
                                :value="doc"
                            >
                                {{ t(`docs.${doc}`) }}
                            </option>
                        </select>
                    </div>
                    <div :class="field">
                        <label for="task-due" :class="label">{{
                            t('tasks.deadline')
                        }}</label>
                        <select
                            id="task-due"
                            v-model="form.dueOn"
                            :class="control"
                        >
                            <option
                                v-for="d in [0, 1, 3, 7]"
                                :key="d"
                                :value="inDays(d)"
                            >
                                {{ t(`tasks.due.${d}`) }} · {{ inDays(d) }}
                            </option>
                        </select>
                    </div>
                </div>

                <fieldset :class="field">
                    <legend :class="label">{{ t('tasks.assignTo') }}</legend>
                    <div
                        class="grid max-h-32 grid-cols-2 gap-1.5 overflow-auto pt-1"
                    >
                        <label
                            v-for="person in options.people"
                            :key="person.id"
                            class="flex items-center gap-2 text-[12.5px]"
                        >
                            <input
                                v-model="form.assignees"
                                type="checkbox"
                                :value="person.id"
                                class="size-[15px] accent-navy"
                            />
                            {{ person.name }}
                        </label>
                    </div>
                </fieldset>
                <div v-if="form.assignees.length > 1" :class="field">
                    <span :class="label">{{ t('tasks.doneWhen') }}</span>
                    <SegmentedControl
                        v-model="form.rule"
                        :options="[
                            { value: 'any', label: t('tasks.rule.any') },
                            { value: 'every', label: t('tasks.rule.every') },
                        ]"
                        :label="t('tasks.doneWhen')"
                        class="self-start"
                    />
                </div>
                <div :class="field">
                    <label for="task-details" :class="label">{{
                        t('tasks.details')
                    }}</label>
                    <textarea
                        id="task-details"
                        v-model="form.description"
                        rows="3"
                        maxlength="2000"
                        class="w-full rounded-[9px] border border-line-2 bg-surface px-[11px] py-2 text-sm"
                    />
                </div>
                <p
                    v-for="(message, key) in errors"
                    :key="key"
                    role="alert"
                    class="text-[12.5px] text-bad"
                >
                    {{ message }}
                </p>
            </div>
            <div v-else class="grid place-items-center py-8"><Spinner /></div>

            <DialogFooter class="gap-2">
                <Button variant="secondary" @click="closeNewTask()">{{
                    t('inland.cancel')
                }}</Button>
                <Button
                    :disabled="
                        processing ||
                        !form.title.trim() ||
                        form.assignees.length === 0
                    "
                    data-test="task-save"
                    @click="save"
                >
                    <Spinner v-if="processing" />
                    <Send v-else class="size-4" />
                    {{ t('tasks.send') }}
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
