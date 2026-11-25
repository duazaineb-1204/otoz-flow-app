<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { Check, Lock, Minus } from 'lucide-vue-next';
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import Pill from '@/components/flow/Pill.vue';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import type { CarDetails } from '@/types';

/**
 * Blueprint (design `blueprint` modal): the car's whole path at a glance,
 * every step with its status, what is left, and the team and target.
 */
const props = defineProps<{ car: CarDetails }>();
const open = defineModel<boolean>('open', { required: true });

const { t } = useI18n();
const stages = computed(() => usePage().props.stages);
const report = (key: string) => props.car.report.find((r) => r.key === key);
const label = (key: string) => {
    const [scope, field] = key.split('.');

    return scope === 'doc' ? t(`docs.${field}`) : t(`req.${scope}.${field}`);
};
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent
            class="max-h-[85vh] overflow-auto sm:max-w-2xl"
            data-test="blueprint"
        >
            <DialogHeader>
                <DialogTitle>{{
                    t('help.blueprint', { folder: car.folderNo })
                }}</DialogTitle>
                <DialogDescription>{{
                    t('help.blueprintNote')
                }}</DialogDescription>
            </DialogHeader>
            <ol class="flex flex-col">
                <li
                    v-for="stage in stages"
                    :key="stage.key"
                    class="flex items-start gap-3 border-t border-line py-2 first:border-t-0"
                    :class="
                        report(stage.key)?.status === 'skipped'
                            ? 'opacity-60'
                            : ''
                    "
                >
                    <span
                        class="mt-0.5 grid size-6 shrink-0 place-items-center rounded-full text-[11px] font-bold text-white"
                        :style="{ background: `var(--st${stage.position})` }"
                    >
                        <Check
                            v-if="report(stage.key)?.status === 'done'"
                            class="size-3.5"
                        />
                        <Minus
                            v-else-if="report(stage.key)?.status === 'skipped'"
                            class="size-3.5"
                        />
                        <Lock
                            v-else-if="report(stage.key)?.status === 'locked'"
                            class="size-3"
                        />
                        <template v-else>{{ stage.position + 1 }}</template>
                    </span>
                    <div class="min-w-0 flex-1 text-[12.5px]">
                        <div class="flex flex-wrap items-center gap-1.5">
                            <b class="text-[13px]">{{
                                t(`stages.${stage.key}`)
                            }}</b>
                            <Pill
                                v-if="report(stage.key)?.status === 'current'"
                                tone="navy"
                                >{{ t('drawer.stepCurrent') }}</Pill
                            >
                            <span class="text-ink-3"
                                >{{ stage.teams.join(' + ') }} ·
                                {{
                                    t('help.target', { days: stage.target })
                                }}</span
                            >
                        </div>
                        <p
                            v-if="
                                report(stage.key)?.status !== 'skipped' &&
                                report(stage.key)?.status !== 'done' &&
                                report(stage.key)?.missing.length
                            "
                            class="text-ink-2"
                        >
                            {{ t('help.left') }}
                            {{
                                report(stage.key)!
                                    .missing.map(label)
                                    .join(t('dispatch.separator'))
                            }}
                        </p>
                        <p
                            v-else-if="report(stage.key)?.status === 'skipped'"
                            class="text-ink-3"
                        >
                            {{ t('help.skipped') }}
                        </p>
                    </div>
                </li>
            </ol>
        </DialogContent>
    </Dialog>
</template>
