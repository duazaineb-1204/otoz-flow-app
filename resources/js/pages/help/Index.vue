<script setup lang="ts">
import { Head, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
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

defineOptions({ inheritAttrs: false });

/**
 * Help & words (PLAN.md 2.2): a short tour, how a car moves (the stage
 * cards from the stage catalogue), the rules Flow checks, and a glossary.
 */
const { t } = useI18n();
const stages = computed(() => usePage().props.stages);

const RULES = [
    'complete',
    'documents',
    'inland',
    'pakistan',
    'inspection',
    'blRelease',
    'cancel',
    'claims',
] as const;
const WORDS = [
    'ad',
    'ec',
    'ic',
    'ed',
    'bl',
    'copyBl',
    'surrender',
    'shaken',
    'recycle',
    'consignee',
    'inland',
    'workingDays',
] as const;
const TOUR = ['board', 'drawer', 'complete', 'documents', 'alerts'] as const;

// Today's 'Take the tour' opens Help with ?tour=1.
const tourOpen = ref(
    typeof window !== 'undefined' &&
        new URLSearchParams(window.location.search).has('tour'),
);
const tourStep = ref(0);
</script>

<template>
    <Head :title="t('nav.help')" />

    <div class="flex max-w-[980px] flex-col gap-4 px-6 py-5 max-[620px]:px-4">
        <PageHeader :title="t('nav.help')" :description="t('help.subtitle')">
            <template #actions>
                <Button
                    data-test="start-tour"
                    @click="
                        tourStep = 0;
                        tourOpen = true;
                    "
                    >{{ t('help.tour') }}</Button
                >
            </template>
        </PageHeader>

        <section class="rounded-2xl bg-surface px-4 py-3.5 shadow-card">
            <h2 class="mb-2 text-[15px] font-[650]">
                {{ t('help.howTitle') }}
            </h2>
            <div class="grid grid-cols-2 gap-2 max-[620px]:grid-cols-1">
                <div
                    v-for="stage in stages"
                    :key="stage.key"
                    class="rounded-xl border-l-[3px] bg-surface-2 px-3 py-2 text-[12.5px]"
                    :style="{ borderLeftColor: `var(--st${stage.position})` }"
                    :data-test="`help-stage-${stage.key}`"
                >
                    <div class="flex flex-wrap items-center gap-1.5">
                        <b>{{ t(`stages.${stage.key}`) }}</b>
                        <Pill>{{ stage.teams.join(' + ') }}</Pill>
                        <Pill v-if="stage.condition" tone="info">{{
                            t('help.ifNeeded')
                        }}</Pill>
                        <span class="ml-auto text-ink-3">{{
                            t('help.target', { days: stage.target })
                        }}</span>
                    </div>
                    <p class="mt-1 text-ink-2">
                        {{ t(`help.stages.${stage.key}`) }}
                    </p>
                </div>
            </div>
        </section>

        <section class="rounded-2xl bg-surface px-4 py-3.5 shadow-card">
            <h2 class="mb-2 text-[15px] font-[650]">
                {{ t('help.rulesTitle') }}
            </h2>
            <ul class="list-disc pl-5 text-[13px] leading-relaxed">
                <li v-for="rule in RULES" :key="rule">
                    {{ t(`help.rules.${rule}`) }}
                </li>
            </ul>
        </section>

        <section class="rounded-2xl bg-surface px-4 py-3.5 shadow-card">
            <h2 class="mb-2 text-[15px] font-[650]">
                {{ t('help.wordsTitle') }}
            </h2>
            <dl
                class="grid grid-cols-[max-content_1fr] gap-x-4 gap-y-2 text-[13px]"
            >
                <template v-for="word in WORDS" :key="word">
                    <dt class="font-semibold">
                        {{ t(`help.words.${word}.term`) }}
                    </dt>
                    <dd class="text-ink-2">
                        {{ t(`help.words.${word}.meaning`) }}
                    </dd>
                </template>
            </dl>
        </section>
    </div>

    <Dialog v-model:open="tourOpen">
        <DialogContent data-test="tour">
            <DialogHeader>
                <DialogTitle>{{
                    t(`help.tourSteps.${TOUR[tourStep]}.title`)
                }}</DialogTitle>
                <DialogDescription>{{
                    t('help.tourCount', {
                        step: tourStep + 1,
                        total: TOUR.length,
                    })
                }}</DialogDescription>
            </DialogHeader>
            <p class="text-[13px]">
                {{ t(`help.tourSteps.${TOUR[tourStep]}.text`) }}
            </p>
            <DialogFooter class="gap-2">
                <Button
                    v-if="tourStep > 0"
                    variant="secondary"
                    @click="tourStep--"
                    >{{ t('carsPage.prev') }}</Button
                >
                <Button v-if="tourStep < TOUR.length - 1" @click="tourStep++">{{
                    t('carsPage.next')
                }}</Button>
                <Button v-else @click="tourOpen = false">{{
                    t('help.done')
                }}</Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
