<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { Check } from 'lucide-vue-next';
import { ref } from 'vue';
import { useI18n } from 'vue-i18n';
import LifecycleController from '@/actions/App/Http/Controllers/LifecycleController';
import type { ClaimKey, ClaimsSummary } from '@/lib/closing';
import { openClaimsText, visibleClaims } from '@/lib/closing';

/**
 * "Claims and fully-completed checklist" (design `completedPanel()`): the
 * delay, rebate and (with shaken) shaken claims, and what is still open
 * before the car is Fully Completed. Worked at Completed, and while the
 * car is Partially Completed.
 */
const props = defineProps<{
    carId: number;
    claims: ClaimsSummary;
    lifecycle: string;
}>();

const { t } = useI18n();
const saving = ref<ClaimKey | null>(null);
const error = ref<string | null>(null);

function save(claim: ClaimKey, status: string): void {
    error.value = null;
    saving.value = claim;

    router.patch(
        LifecycleController.claim.url({ car: props.carId }),
        { claim, status: status || null },
        {
            preserveScroll: true,
            preserveState: true,
            onError: (e) => (error.value = e.status ?? e.claim ?? null),
            onFinish: () => (saving.value = null),
        },
    );
}
</script>

<template>
    <section
        class="flex flex-col gap-3 rounded-2xl bg-surface px-4 py-3.5 shadow-card"
        data-test="claims-panel"
    >
        <h2 class="text-[15px] font-[650]">{{ t('closing.title') }}</h2>

        <div class="grid grid-cols-3 gap-x-4 gap-y-3 max-[820px]:grid-cols-1">
            <div
                v-for="claim in visibleClaims(claims)"
                :key="claim"
                class="flex flex-col gap-[5px]"
            >
                <label
                    :for="`claim-${claim}`"
                    class="flex items-center gap-1.5 text-[12.5px] font-semibold text-ink-2"
                >
                    {{ t(`closing.claim.${claim}`) }}
                    <span
                        v-if="saving === claim"
                        class="text-[11px] font-normal text-ink-3"
                        >{{ t('stageWork.saving') }}</span
                    >
                </label>
                <select
                    :id="`claim-${claim}`"
                    class="h-9 w-full rounded-[9px] border bg-surface px-[11px] text-sm disabled:cursor-not-allowed disabled:opacity-60"
                    :class="
                        claims.claims[claim].done
                            ? 'border-line-2'
                            : 'border-bad'
                    "
                    :value="claims.claims[claim].status ?? ''"
                    :disabled="!claims.editable"
                    :data-test="`claim-${claim}`"
                    @change="
                        save(claim, ($event.target as HTMLSelectElement).value)
                    "
                >
                    <option value="">{{ t('stageWork.choose') }}</option>
                    <option
                        v-for="option in claims.claims[claim].options"
                        :key="option"
                        :value="option"
                    >
                        {{ t(`closing.status.${option}`) }}
                    </option>
                </select>
            </div>
        </div>
        <p
            v-if="!claims.claims.shaken.applies"
            class="text-[11.5px] text-ink-3"
        >
            {{ t('closing.noShaken') }}
        </p>

        <p v-if="error" role="alert" class="text-[12.5px] text-bad">
            {{ error }}
        </p>

        <div
            v-if="claims.pending.length"
            class="rounded-xl bg-surface-2 px-3.5 py-2.5 text-[12.5px]"
            data-test="claims-open"
        >
            <b>{{ t('closing.stillOpen') }}</b>
            {{ openClaimsText(claims.pending, t) }}.
        </div>
        <div
            v-else
            class="flex items-start gap-2 rounded-xl bg-ok-bg px-3.5 py-2.5 text-[12.5px] text-ok"
            data-test="claims-done"
        >
            <Check class="mt-0.5 size-4 shrink-0" />
            {{
                lifecycle === 'fully_completed'
                    ? t('closing.fullyCompleted')
                    : t('closing.allClosed')
            }}
        </div>
    </section>
</template>
