<script setup lang="ts">
import { ChevronDown, Lock } from 'lucide-vue-next';
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import StageFieldInput from '@/components/car/StageFieldInput.vue';
import Pill from '@/components/flow/Pill.vue';
import { usePreferences } from '@/composables/usePreferences';
import type { StageField } from '@/lib/stageWork';
import { layoutFields } from '@/lib/stageWork';
import type { StageReport } from '@/types';

/**
 * A stage's fields (design `stageWork()`): two columns, Export Cert split
 * into the Japan and Pakistan sides. Basic mode keeps only what is left to
 * fill open; Advanced shows everything.
 */
const props = defineProps<{
    carId: number;
    stage: string;
    fields: StageField[];
    report: StageReport;
    japanSideComplete: boolean;
}>();

const { t } = useI18n();
const { uiMode } = usePreferences();

const layout = computed(() => layoutFields(props.fields, uiMode.value));
const missing = computed(() => new Set(props.report.missing));
</script>

<template>
    <section
        v-if="fields.length === 0"
        class="rounded-2xl bg-surface px-4 py-3.5 text-ink-2 shadow-card"
        data-test="stage-no-fields"
    >
        {{ t(`stageWork.noFields.${stage}`) }}
    </section>

    <section
        v-else
        class="flex flex-col gap-4 rounded-2xl bg-surface px-4 py-3.5 shadow-card"
        data-test="stage-fields"
    >
        <div
            v-for="(block, index) in layout.open"
            :key="`${block.group}-${index}`"
            class="flex flex-col gap-3"
        >
            <h3
                v-if="block.group"
                class="flex items-center gap-2 text-[13px] font-[650]"
            >
                {{ t(`stageWork.groups.${block.group}`) }}
                <Pill v-if="block.group === 'pk' && !japanSideComplete">
                    <Lock class="size-3" />{{ t('stageWork.pkLocked') }}
                </Pill>
            </h3>
            <div
                class="grid grid-cols-2 gap-x-4 gap-y-3 max-[820px]:grid-cols-1"
            >
                <StageFieldInput
                    v-for="field in block.fields"
                    :key="field.key"
                    :car-id="carId"
                    :stage="stage"
                    :field="field"
                    :required="
                        missing.has(field.key) && field.lock !== 'car_closed'
                    "
                />
            </div>
        </div>

        <details
            v-if="layout.filled.length"
            class="group"
            data-test="already-filled"
        >
            <summary
                class="flex cursor-pointer list-none items-center gap-1.5 text-[12.5px] font-semibold text-ink-2"
            >
                <ChevronDown
                    class="size-4 transition-transform group-open:rotate-180"
                />
                {{
                    t('stageWork.alreadyFilled', {
                        count: layout.filled.length,
                    })
                }}
            </summary>
            <div
                class="mt-3 grid grid-cols-2 gap-x-4 gap-y-3 max-[820px]:grid-cols-1"
            >
                <StageFieldInput
                    v-for="field in layout.filled"
                    :key="field.key"
                    :car-id="carId"
                    :stage="stage"
                    :field="field"
                    :required="false"
                />
            </div>
        </details>

        <p v-if="layout.hidden" class="text-[11.5px] text-ink-3">
            {{ t('stageWork.hiddenNote', { count: layout.hidden }) }}
        </p>
    </section>
</template>
