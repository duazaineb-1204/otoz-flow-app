<script setup lang="ts">
import { Ban, CircleCheck, Lock } from 'lucide-vue-next';
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import { Button } from '@/components/ui/button';
import type { Stage, StageReport } from '@/types';

/**
 * "What to do now" (design `.todo` card): what the rules say this stage
 * still needs, and "Mark … as completed" once nothing is missing or
 * blocking.
 */
const props = defineProps<{
    stage: Stage;
    report: StageReport;
    current: string;
    editable: boolean;
    /** A closed car (cancelled, completed, re-auctioned) has nothing to do. */
    lifecycle: string;
    /** Car Sale to Forwarder: the car can be cancelled from here. */
    cancellable?: boolean;
    /** This is the latest completed stage and no request is waiting. */
    reopenable?: boolean;
}>();

const emit = defineEmits<{ complete: []; cancel: []; reopen: [] }>();

const { t } = useI18n();

const name = computed(() => t(`stages.${props.stage.key}`));
const colour = computed(() => `var(--st${props.stage.position})`);

const label = (key: string) => {
    const [scope, field] = key.split('.');

    return scope === 'doc' ? t(`docs.${field}`) : t(`req.${scope}.${field}`);
};
</script>

<template>
    <section
        class="flex flex-col gap-3 rounded-2xl bg-surface px-4 py-3.5"
        :style="{
            boxShadow:
                report.status === 'current'
                    ? `0 0 0 2px ${colour}, var(--shadow-card)`
                    : 'var(--shadow-card)',
        }"
        data-test="stage-summary"
    >
        <h2 class="text-eyebrow">
            {{ t('drawer.work.todo', { stage: name }) }}
        </h2>

        <div
            v-if="report.status === 'done'"
            class="flex flex-wrap items-center gap-2 rounded-xl bg-ok-bg px-3.5 py-2.5 text-ok"
        >
            <span class="flex-1">
                {{ t('drawer.work.done', { stage: name }) }}
                <span class="text-ink-2">{{
                    reopenable ? t('reopen.askHint') : t('reopen.latestHint')
                }}</span>
            </span>
            <Button
                v-if="reopenable"
                size="sm"
                variant="secondary"
                data-test="ask-reopen"
                @click="emit('reopen')"
                >{{ t('reopen.ask') }}</Button
            >
        </div>
        <p
            v-else-if="report.status === 'skipped'"
            class="rounded-xl bg-surface-2 px-3.5 py-2.5 text-ink-2"
        >
            {{ t('drawer.work.skipped', { stage: name }) }}
        </p>
        <p
            v-else-if="lifecycle !== 'active'"
            class="flex items-center gap-2 rounded-xl bg-surface-2 px-3.5 py-2.5 text-ink-2"
            data-test="summary-closed"
        >
            <Lock class="size-4" />
            {{
                t('drawer.work.closed', {
                    status: t(`drawer.lifecycle.${lifecycle}`),
                })
            }}
        </p>
        <p
            v-else-if="report.status === 'locked'"
            class="flex items-center gap-2 rounded-xl bg-surface-2 px-3.5 py-2.5 text-ink-2"
        >
            <Lock class="size-4" />
            {{ t('drawer.work.locked', { stage: t(`stages.${current}`) }) }}
        </p>

        <template
            v-if="
                lifecycle === 'active' &&
                report.status !== 'skipped' &&
                report.status !== 'done'
            "
        >
            <div
                v-if="report.blockers.length"
                class="rounded-xl bg-warn-bg px-3.5 py-2.5"
            >
                <b class="text-warn">{{ t('drawer.work.blockedBy') }}</b>
                <ul class="mt-1 list-disc pl-5">
                    <li v-for="blocker in report.blockers" :key="blocker">
                        {{ t(`blockers.${blocker}`) }}
                    </li>
                </ul>
            </div>

            <div v-if="report.missing.length">
                <p class="font-semibold">
                    {{
                        t(
                            'drawer.work.fill',
                            { count: report.missing.length },
                            report.missing.length,
                        )
                    }}
                </p>
                <ul
                    class="mt-1 grid grid-cols-2 gap-x-4 gap-y-1 pl-5 max-[820px]:grid-cols-1"
                    data-test="missing-list"
                >
                    <li
                        v-for="key in report.missing"
                        :key="key"
                        class="list-disc text-ink-2"
                    >
                        {{ label(key) }}
                    </li>
                </ul>
            </div>
            <p
                v-else-if="!report.blockers.length"
                class="font-semibold text-ok"
            >
                {{ t('drawer.work.ready', { stage: name }) }}
            </p>

            <div
                v-if="report.documents.length"
                class="text-[12.5px] text-ink-2"
            >
                {{ t('drawer.work.documents') }}
                {{ report.documents.map(label).join(', ') }}
            </div>

            <div class="flex items-center gap-2">
                <div
                    class="h-1.5 flex-1 overflow-hidden rounded-full bg-surface-2"
                >
                    <i
                        class="block h-full rounded-full"
                        :style="{
                            width: `${report.progress}%`,
                            background: colour,
                        }"
                    />
                </div>
                <span class="text-[11.5px] text-ink-3 tabular-nums">
                    {{
                        t('drawer.work.progress', {
                            done: report.met,
                            total: report.total,
                        })
                    }}
                </span>
            </div>

            <div
                v-if="report.status === 'current' && editable"
                class="flex flex-wrap items-center gap-2"
            >
                <Button
                    :disabled="!report.canComplete"
                    data-test="mark-completed"
                    @click="emit('complete')"
                >
                    <CircleCheck class="size-4" />
                    {{ t('complete.button', { stage: name }) }}
                </Button>
                <Button
                    v-if="cancellable"
                    size="sm"
                    variant="ghost"
                    class="ml-auto text-bad hover:text-bad"
                    data-test="cancel-car"
                    @click="emit('cancel')"
                >
                    <Ban class="size-[14px]" />
                    {{ t('closing.cancel') }}
                </Button>
            </div>
        </template>
    </section>
</template>
