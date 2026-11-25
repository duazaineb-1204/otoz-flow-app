<script setup lang="ts">
import { Lock } from 'lucide-vue-next';
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import Pill from '@/components/flow/Pill.vue';
import { useCarDrawer } from '@/composables/useCarDrawer';
import { useInitials } from '@/composables/useInitials';
import type { BoardCar } from '@/lib/board';
import { nextActionText } from '@/lib/board';
import { inlandTone } from '@/lib/inland';

/**
 * A car on the Board (design `card()`): left edge in the stage colour,
 * folder, late pill, car, chassis, destination, next step, owner and
 * stage progress.
 */
const props = defineProps<{
    car: BoardCar;
    position: number;
}>();

const { t } = useI18n();
const { getInitials } = useInitials();
const { openCar } = useCarDrawer();

const colour = computed(() => `var(--st${props.position})`);
const next = computed(() => nextActionText(props.car.next, t));
const title = computed(() =>
    [props.car.year, props.car.make, props.car.model].filter(Boolean).join(' '),
);
</script>

<template>
    <button
        type="button"
        class="block w-full rounded-[12px] border-l-[3px] bg-surface px-3 py-[11px] text-left shadow-card transition-shadow hover:shadow-[0_0_0_1px_var(--line-2),0_6px_16px_rgba(16,32,56,.1)]"
        :style="{ borderLeftColor: colour }"
        :data-test="`car-card-${car.id}`"
        @click="openCar(car.id)"
    >
        <div class="flex flex-wrap items-center gap-1.5">
            <span
                class="font-mono text-[15px] font-bold whitespace-nowrap text-navy"
                >{{ car.folderNo }}</span
            >
            <Pill
                :tone="car.late ? 'bad' : 'neutral'"
                class="ml-auto tabular-nums"
            >
                {{
                    car.late
                        ? t('board.lateDays', { days: car.days })
                        : t('board.days', { days: car.days })
                }}
            </Pill>
        </div>
        <div class="mt-0.5 font-semibold">{{ title }}</div>
        <div class="mt-0.5 flex flex-wrap gap-2 text-[12px] text-ink-2">
            <span class="font-mono">{{ car.chassisNo }}</span>
            <span v-if="car.destination">→ {{ car.destination }}</span>
        </div>
        <div
            v-if="car.inland"
            class="mt-0.5 flex flex-wrap items-center gap-2 text-[12px] text-ink-2"
            data-test="card-inland"
        >
            <span>{{ t(`opt.${car.inland.source ?? 'auction_site'}`) }}</span>
            <span>{{ car.inland.company ?? t('inland.noCompany') }}</span>
            <Pill :tone="inlandTone(car.inland.status, car.inland.overdue)">{{
                t(`inland.status.${car.inland.status}`)
            }}</Pill>
        </div>
        <div class="mt-2 border-t border-line pt-2 text-[12px] text-ink-2">
            <Lock
                v-if="car.blockers.length"
                class="mr-1 inline size-[13px] text-warn"
                aria-hidden="true"
            />
            <b class="text-ink">{{ t('board.next') }}:</b> {{ next }}
        </div>
        <div class="mt-2 flex items-center gap-2">
            <span
                class="grid size-[22px] shrink-0 place-items-center rounded-full text-[9.5px] font-bold"
                :class="
                    car.owner
                        ? 'bg-navy text-navy-ink'
                        : 'border border-dashed border-line-2 text-ink-3'
                "
                :title="car.owner?.name ?? t('board.unassigned')"
                >{{ car.owner ? getInitials(car.owner.name) : '?' }}</span
            >
            <div
                class="h-1.5 flex-1 overflow-hidden rounded-full bg-surface-2"
                role="progressbar"
                :aria-valuenow="car.progress"
                aria-valuemin="0"
                aria-valuemax="100"
                :aria-label="t('board.progress', { percent: car.progress })"
            >
                <i
                    class="block h-full rounded-full"
                    :style="{ width: `${car.progress}%`, background: colour }"
                />
            </div>
            <span class="text-[11.5px] text-ink-3 tabular-nums"
                >{{ car.progress }}%</span
            >
        </div>
    </button>
</template>
