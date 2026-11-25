<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import LifecycleController from '@/actions/App/Http/Controllers/LifecycleController';
import Chip from '@/components/flow/Chip.vue';
import PageHeader from '@/components/flow/PageHeader.vue';
import Pill from '@/components/flow/Pill.vue';
import { Button } from '@/components/ui/button';
import { useCarDrawer } from '@/composables/useCarDrawer';
import { formatMoney } from '@/lib/carDrawer';
import { profitTone } from '@/lib/inspection';
import type { Money } from '@/lib/stageWork';

defineOptions({ inheritAttrs: false });

/**
 * Outcomes (PLAN.md 2.2): how cars ended up. Cancelled (release),
 * Re-auction (P/L), Open claims, Tax docs 200+ days, Fully Completed,
 * Archive.
 */
type Base = {
    id: number;
    folderNo: string;
    title: string;
    dealer: string | null;
};
type Tab =
    'cancelled' | 'reauction' | 'openClaims' | 'taxDocs' | 'fully' | 'archive';

const props = defineProps<{
    cancelled: (Base & {
        reason: string | null;
        note: string | null;
        at: string | null;
        stage: string | null;
        releasable: boolean;
    })[];
    reauction: (Base & {
        status: string;
        reason: string | null;
        method: string | null;
        where: string | null;
        purchase: Money | null;
        sale: Money | null;
        profitLoss: Money | null;
    })[];
    openClaims: (Base & { pending: string[] })[];
    taxDocs: (Base & {
        purchased: string | null;
        days: number;
        missing: string[];
        lifecycle: string;
        stage: string;
    })[];
    fully: (Base & { lifecycle: string; at: string | null })[];
    archive: (Base & { lifecycle: string; at: string | null })[];
    retentionMonths: number;
}>();

const { t, locale } = useI18n();
const { openCar } = useCarDrawer();
const tab = ref<Tab>('cancelled');
const tabs: Tab[] = [
    'cancelled',
    'reauction',
    'openClaims',
    'taxDocs',
    'fully',
    'archive',
];
const rows = computed(() => props[tab.value] as Base[]);

const money = (value: Money | null) =>
    value ? formatMoney(value.amount, value.currency, locale.value) : '—';

function release(id: number): void {
    router.post(
        LifecycleController.release.url({ car: id }),
        {},
        { preserveScroll: true },
    );
}
</script>

<template>
    <Head :title="t('nav.outcomes')" />

    <div class="flex flex-col gap-4 px-6 py-5 max-[620px]:px-4">
        <PageHeader
            :title="t('nav.outcomes')"
            :description="t('outcomes.subtitle')"
        />

        <div class="flex flex-wrap gap-1.5" role="tablist">
            <Chip
                v-for="key in tabs"
                :key="key"
                role="tab"
                :pressed="tab === key"
                :count="props[key].length"
                @click="tab = key"
                >{{ t(`outcomes.tabs.${key}`) }}</Chip
            >
        </div>

        <p v-if="tab === 'archive'" class="text-[12px] text-ink-3">
            {{ t('outcomes.archiveNote', { months: retentionMonths }) }}
        </p>

        <section class="rounded-2xl bg-surface shadow-card">
            <p
                v-if="rows.length === 0"
                class="px-4 py-8 text-center text-ink-2"
            >
                {{ t('outcomes.empty') }}
            </p>
            <ul>
                <li
                    v-for="row in rows"
                    :key="row.id"
                    class="flex flex-wrap items-center gap-3 border-t border-line px-4 py-2.5 text-[12.5px] first:border-t-0"
                    :data-test="`outcome-${tab}-${row.id}`"
                >
                    <button
                        type="button"
                        class="font-mono font-semibold text-navy hover:underline"
                        @click="openCar(row.id)"
                    >
                        {{ row.folderNo }}
                    </button>
                    <span class="min-w-0 flex-1">
                        {{ row.title
                        }}<span v-if="row.dealer" class="text-ink-3">
                            · {{ row.dealer }}</span
                        >
                        <span class="block text-ink-2">
                            <template v-if="tab === 'cancelled'">
                                {{ t(`closing.reasons.${(row as any).reason}`)
                                }}<template v-if="(row as any).note">
                                    · {{ (row as any).note }}</template
                                >
                                ·
                                {{
                                    (row as any).stage
                                        ? t(`stages.${(row as any).stage}`)
                                        : ''
                                }}
                                · {{ (row as any).at }}
                            </template>
                            <template v-else-if="tab === 'reauction'">
                                {{
                                    (row as any).method
                                        ? t(
                                              `inspection.sale.methods.${(row as any).method}`,
                                          )
                                        : t('outcomes.waitingSale')
                                }}
                                <template v-if="(row as any).where">
                                    · {{ (row as any).where }}</template
                                >
                                · {{ money((row as any).purchase) }} →
                                {{ money((row as any).sale) }}
                            </template>
                            <template v-else-if="tab === 'openClaims'">
                                {{ t('outcomes.toRecover') }}
                                {{
                                    (row as any).pending
                                        .map((c: string) =>
                                            t(`closing.claim.${c}`),
                                        )
                                        .join(', ')
                                }}
                            </template>
                            <template v-else-if="tab === 'taxDocs'">
                                {{
                                    t('outcomes.missingDocs', {
                                        docs: (row as any).missing
                                            .map((d: string) => t(`docs.${d}`))
                                            .join(', '),
                                    })
                                }}
                                ·
                                {{
                                    t('outcomes.bought', {
                                        date: (row as any).purchased,
                                        days: (row as any).days,
                                    })
                                }}
                            </template>
                            <template v-else>
                                {{
                                    t(
                                        `drawer.lifecycle.${(row as any).lifecycle}`,
                                    )
                                }}<template v-if="(row as any).at">
                                    · {{ (row as any).at }}</template
                                >
                            </template>
                        </span>
                    </span>
                    <Pill
                        v-if="tab === 'reauction' && (row as any).profitLoss"
                        :tone="profitTone((row as any).profitLoss)"
                        >{{ money((row as any).profitLoss) }}</Pill
                    >
                    <Pill v-if="tab === 'taxDocs'" tone="bad">{{
                        t('board.days', { days: (row as any).days })
                    }}</Pill>
                    <Button
                        v-if="tab === 'cancelled' && (row as any).releasable"
                        size="sm"
                        variant="secondary"
                        @click="release(row.id)"
                        >{{ t('closing.release') }}</Button
                    >
                    <Button
                        v-else
                        size="sm"
                        variant="ghost"
                        @click="openCar(row.id)"
                        >{{ t('alerts.open') }}</Button
                    >
                </li>
            </ul>
        </section>
    </div>
</template>
