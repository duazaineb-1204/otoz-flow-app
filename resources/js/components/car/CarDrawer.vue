<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import {
    Ban,
    Car as CarIcon,
    FileText,
    LayoutGrid,
    Maximize2,
    Minimize2,
    PanelRightClose,
    Sparkles,
    X,
} from 'lucide-vue-next';
import {
    DialogContent,
    DialogDescription,
    DialogOverlay,
    DialogPortal,
    DialogRoot,
    DialogTitle,
} from 'reka-ui';
import { computed, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import LifecycleController from '@/actions/App/Http/Controllers/LifecycleController';
import ActivityTab from '@/components/car/ActivityTab.vue';
import BlueprintDialog from '@/components/car/BlueprintDialog.vue';
import CancelCarDialog from '@/components/car/CancelCarDialog.vue';
import CarDetailsTab from '@/components/car/CarDetailsTab.vue';
import CarStepper from '@/components/car/CarStepper.vue';
import CertificateExpiryBanner from '@/components/car/CertificateExpiryBanner.vue';
import ChatTab from '@/components/car/ChatTab.vue';
import ClaimsPanel from '@/components/car/ClaimsPanel.vue';
import CompleteStageDialog from '@/components/car/CompleteStageDialog.vue';
import DispatchPanel from '@/components/car/DispatchPanel.vue';
import DocumentDialogs from '@/components/car/DocumentDialogs.vue';
import DocumentsTab from '@/components/car/DocumentsTab.vue';
import EditIdentityDialog from '@/components/car/EditIdentityDialog.vue';
import InlandAnotherDialog from '@/components/car/InlandAnotherDialog.vue';
import InlandPanel from '@/components/car/InlandPanel.vue';
import InspectionFailurePanel from '@/components/car/InspectionFailurePanel.vue';
import PaymentDialog from '@/components/car/PaymentDialog.vue';
import PaymentHistoryPanel from '@/components/car/PaymentHistoryPanel.vue';
import ReauctionSaleDialog from '@/components/car/ReauctionSaleDialog.vue';
import RecordDispatchDialog from '@/components/car/RecordDispatchDialog.vue';
import ReopenBanner from '@/components/car/ReopenBanner.vue';
import ReopenDialog from '@/components/car/ReopenDialog.vue';
import StageSummary from '@/components/car/StageSummary.vue';
import StageWorkFields from '@/components/car/StageWorkFields.vue';
import Pill from '@/components/flow/Pill.vue';
import { Button } from '@/components/ui/button';
import { useCarDrawer } from '@/composables/useCarDrawer';
import { useDocumentDialogs } from '@/composables/useDocumentDialogs';
import { useNewTask } from '@/composables/useNewTask';
import { usePaymentDialog } from '@/composables/usePaymentDialog';
import type { PaymentValue } from '@/lib/stageWork';

/**
 * The car record (design `drawer()`): a 760px panel from the right over a
 * scrim, or full page, or minimised to a chip. Header, 11-step stepper,
 * tabs. The open car comes from the shared prop `drawer` (?car=<id>).
 */
type Tab = 'work' | 'documents' | 'chat' | 'activity' | 'details';

const { t } = useI18n();
const page = usePage();
const { minimized, fullPage, closeCar } = useCarDrawer();

const car = computed(() => page.props.drawer);
const stages = computed(() => page.props.stages);
const tab = ref<Tab>('work');
const selected = ref<string>('');
const editOpen = ref(false);
const completeOpen = ref(false);
const anotherOpen = ref(false);
const saleOpen = ref(false);
const dispatchOpen = ref(false);
const cancelOpen = ref(false);
const reopenOpen = ref(false);
const blueprintOpen = ref(false);
const documentDialogs = useDocumentDialogs();
const newTask = useNewTask();
const releasing = ref(false);

function release(): void {
    if (!car.value) {
        return;
    }

    releasing.value = true;
    router.post(
        LifecycleController.release.url({ car: car.value.id }),
        {},
        {
            preserveScroll: true,
            preserveState: true,
            onFinish: () => (releasing.value = false),
        },
    );
}
const { paymentOpen } = usePaymentDialog();

/** A stage field's value from the drawer payload. */
function fieldValue(stage: string, key: string): unknown {
    return car.value?.fields[stage]?.find((f) => f.key === key)?.value ?? null;
}

const payment = computed(
    () =>
        fieldValue('finance', 'finance.payment_status') as PaymentValue | null,
);
const surrender = computed(
    () =>
        fieldValue('bl_release', 'bl_release.bl_dispatch_method') ===
        'surrender',
);

// A newly opened car starts on its current stage's work; after a stage is
// completed the stepper follows the car to its new stage.
watch(
    () => [car.value?.id, car.value?.stage] as const,
    ([id, stage], previous) => {
        if (id !== previous?.[0]) {
            tab.value = 'work';
        }

        if (id !== previous?.[0] || stage !== previous?.[1]) {
            selected.value = stage ?? '';
        }
    },
    { immediate: true },
);

const open = computed({
    get: () => car.value !== null && !minimized.value,
    set: (value: boolean) => {
        if (
            !value &&
            !editOpen.value &&
            !completeOpen.value &&
            !anotherOpen.value &&
            !saleOpen.value &&
            !dispatchOpen.value &&
            !cancelOpen.value &&
            !reopenOpen.value &&
            !blueprintOpen.value &&
            !documentDialogs.anyOpen.value &&
            newTask.draft.value === null &&
            !paymentOpen.value
        ) {
            closeCar();
        }
    },
});

const selectedStage = computed(
    () => stages.value.find((s) => s.key === selected.value) ?? stages.value[0],
);
const selectedReport = computed(
    () =>
        car.value?.report.find((r) => r.key === selected.value) ??
        car.value?.report[0],
);
const currentStage = computed(() =>
    stages.value.find((s) => s.key === car.value?.stage),
);

const subline = computed(() => {
    if (!car.value) {
        return '';
    }

    const c = car.value;

    return [
        [c.vehicle.year, c.vehicle.make, c.vehicle.model]
            .filter(Boolean)
            .join(' '),
        c.chassisNo,
        [
            c.purchase.auctionSite,
            [c.destination.port, c.destination.country]
                .filter(Boolean)
                .join(', '),
        ]
            .filter(Boolean)
            .join(' → '),
        c.dealer,
        c.owner
            ? t('drawer.owner', { name: c.owner.name })
            : t('drawer.noOwner'),
    ]
        .filter(Boolean)
        .join(' · ');
});

const tabs = computed<{ key: Tab; enabled: boolean }[]>(() => [
    { key: 'work', enabled: true },
    { key: 'documents', enabled: true },
    { key: 'chat', enabled: true },
    { key: 'activity', enabled: true },
    { key: 'details', enabled: true },
]);

const iconButton =
    'grid size-9 shrink-0 place-items-center rounded-[9px] text-ink-2 hover:bg-surface-2 hover:text-ink disabled:cursor-not-allowed disabled:opacity-45 disabled:hover:bg-transparent';
</script>

<template>
    <DialogRoot v-model:open="open">
        <DialogPortal>
            <DialogOverlay
                class="fixed inset-0 z-40 bg-[rgba(9,18,30,.42)] data-[state=open]:animate-in data-[state=open]:fade-in-0"
            />
            <DialogContent
                v-if="car"
                class="fixed inset-y-0 right-0 z-[41] flex flex-col bg-bg shadow-lg outline-none data-[state=open]:animate-in data-[state=open]:slide-in-from-right-8"
                :class="fullPage ? 'w-full' : 'w-[min(760px,100%)]'"
                data-test="car-drawer"
                @open-auto-focus.prevent
            >
                <header
                    class="flex flex-col gap-2.5 border-b border-line bg-surface px-[18px] pt-3.5 pb-2.5"
                >
                    <div class="flex items-start gap-3">
                        <img
                            v-if="car.documents.coverUrl"
                            :src="car.documents.coverUrl"
                            alt=""
                            class="h-11 w-16 shrink-0 rounded-[9px] border border-line object-cover"
                            data-test="cover-photo"
                        />
                        <span
                            v-else
                            class="grid h-11 w-16 shrink-0 place-items-center rounded-[9px] border border-line bg-surface-2 text-ink-3"
                            aria-hidden="true"
                        >
                            <CarIcon class="size-[22px]" />
                        </span>
                        <div class="min-w-0 flex-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <DialogTitle
                                    class="font-mono text-[22px] font-[650]"
                                >
                                    {{ car.folderNo }}
                                </DialogTitle>
                                <template v-if="car.lifecycle === 'active'">
                                    <Pill>
                                        <span
                                            class="size-[9px] rounded-full"
                                            :style="{
                                                background: `var(--st${currentStage?.position ?? 0})`,
                                            }"
                                        />
                                        {{ t(`stages.${car.stage}`) }}
                                    </Pill>
                                    <Pill
                                        :tone="car.late ? 'bad' : 'neutral'"
                                        class="tabular-nums"
                                    >
                                        {{
                                            car.late
                                                ? t('board.lateDays', {
                                                      days: car.days,
                                                  })
                                                : t('board.days', {
                                                      days: car.days,
                                                  })
                                        }}
                                    </Pill>
                                </template>
                                <Pill
                                    v-else
                                    :tone="
                                        car.lifecycle === 'cancelled'
                                            ? 'bad'
                                            : 'ok'
                                    "
                                >
                                    {{ t(`drawer.lifecycle.${car.lifecycle}`) }}
                                </Pill>
                                <Button
                                    v-if="car.closing.releasable"
                                    size="sm"
                                    variant="secondary"
                                    :disabled="releasing"
                                    data-test="release-cancellation"
                                    @click="release"
                                >
                                    {{ t('closing.release') }}
                                </Button>
                            </div>
                            <DialogDescription
                                class="mt-[3px] text-[12.5px] text-ink-2"
                            >
                                {{ subline }}
                            </DialogDescription>
                        </div>
                        <button
                            type="button"
                            disabled
                            :class="iconButton"
                            :aria-label="t('drawer.askCopilot')"
                            :title="t('drawer.comingSoon')"
                        >
                            <Sparkles class="size-[17px]" />
                        </button>
                        <button
                            type="button"
                            :class="[iconButton, 'max-[820px]:hidden']"
                            :aria-label="t('drawer.blueprint')"
                            :title="t('drawer.blueprint')"
                            data-test="open-blueprint"
                            @click="blueprintOpen = true"
                        >
                            <LayoutGrid class="size-[17px]" />
                        </button>
                        <button
                            type="button"
                            :class="[iconButton, 'max-[820px]:hidden']"
                            :aria-label="t('drawer.minimize')"
                            :title="t('drawer.minimize')"
                            data-test="drawer-minimize"
                            @click="minimized = true"
                        >
                            <Minimize2 class="size-[17px]" />
                        </button>
                        <button
                            type="button"
                            :class="[iconButton, 'max-[820px]:hidden']"
                            :aria-label="
                                fullPage
                                    ? t('drawer.panel')
                                    : t('drawer.fullPage')
                            "
                            :title="
                                fullPage
                                    ? t('drawer.panel')
                                    : t('drawer.fullPage')
                            "
                            data-test="drawer-full"
                            @click="fullPage = !fullPage"
                        >
                            <PanelRightClose
                                v-if="fullPage"
                                class="size-[17px]"
                            />
                            <Maximize2 v-else class="size-[17px]" />
                        </button>
                        <button
                            type="button"
                            :class="iconButton"
                            :aria-label="t('drawer.close')"
                            data-test="drawer-close"
                            @click="closeCar"
                        >
                            <X class="size-5" />
                        </button>
                    </div>

                    <CarStepper
                        :stages="stages"
                        :report="car.report"
                        :selected="selected"
                        @select="
                            (key) => {
                                selected = key;
                                tab = 'work';
                            }
                        "
                    />

                    <div
                        role="tablist"
                        class="-mx-[18px] -mb-2.5 flex gap-0.5 overflow-x-auto border-t border-line px-3.5"
                    >
                        <button
                            v-for="item in tabs"
                            :key="item.key"
                            type="button"
                            role="tab"
                            :aria-selected="tab === item.key"
                            :disabled="!item.enabled"
                            :title="
                                item.enabled
                                    ? undefined
                                    : t('drawer.comingSoon')
                            "
                            class="border-b-2 border-transparent px-2.5 py-[9px] font-semibold whitespace-nowrap text-ink-2 disabled:cursor-not-allowed disabled:opacity-45 aria-selected:border-navy aria-selected:text-ink"
                            :data-test="`tab-${item.key}`"
                            @click="tab = item.key"
                        >
                            {{ t(`drawer.tabs.${item.key}`) }}
                        </button>
                    </div>
                </header>

                <div
                    class="flex flex-1 flex-col gap-3.5 overflow-auto px-[18px] pt-4 pb-[30px]"
                >
                    <template v-if="tab === 'work' && selectedReport">
                        <p
                            v-if="selected !== car.stage"
                            class="flex items-center gap-2 text-[12.5px] text-ink-2"
                        >
                            {{
                                t('drawer.viewing', {
                                    stage: t(`stages.${selected}`),
                                })
                            }}
                            ·
                            <Button
                                size="sm"
                                variant="ghost"
                                @click="selected = car.stage"
                            >
                                {{ t('drawer.backToCurrent') }}
                            </Button>
                        </p>
                        <StageSummary
                            :stage="selectedStage"
                            :report="selectedReport"
                            :current="car.stage"
                            :editable="car.lifecycle === 'active'"
                            :lifecycle="car.lifecycle"
                            :cancellable="car.closing.cancellable"
                            :reopenable="
                                car.closing.reopen.stage === selected &&
                                car.closing.reopen.pending === null
                            "
                            @reopen="reopenOpen = true"
                            @cancel="cancelOpen = true"
                            @complete="completeOpen = true"
                        />
                        <CertificateExpiryBanner
                            v-if="selected === 'export_cert' && car.ecExpiry"
                            :expiry="car.ecExpiry"
                            :certificate="t('expiry.ec')"
                        />
                        <div
                            v-if="selected === 'bl_release' && surrender"
                            class="flex items-start gap-2.5 rounded-xl bg-info-bg px-3.5 py-2.5 text-[12.5px]"
                            data-test="surrender-banner"
                        >
                            <FileText
                                class="mt-0.5 size-4 shrink-0 text-info"
                            />
                            <span>{{ t('stageWork.surrender') }}</span>
                        </div>
                        <ReopenBanner :reopen="car.closing.reopen" />
                        <div
                            v-if="car.closing.cancel"
                            class="flex items-start gap-2.5 rounded-xl bg-bad-bg px-3.5 py-2.5 text-[12.5px]"
                            data-test="cancelled-banner"
                        >
                            <Ban class="mt-0.5 size-4 shrink-0 text-bad" />
                            <div>
                                <b>{{
                                    t('closing.cancelledAt', {
                                        stage: car.closing.cancel.stage
                                            ? t(
                                                  `stages.${car.closing.cancel.stage}`,
                                              )
                                            : '',
                                    })
                                }}</b>
                                {{
                                    t(
                                        `closing.reasons.${car.closing.cancel.reason}`,
                                    )
                                }}<template v-if="car.closing.cancel.note">
                                    · {{ car.closing.cancel.note }}</template
                                >
                            </div>
                        </div>
                        <ClaimsPanel
                            v-if="
                                selected === 'completed' && car.closing.claims
                            "
                            :car-id="car.id"
                            :claims="car.closing.claims"
                            :lifecycle="car.lifecycle"
                        />
                        <PaymentHistoryPanel
                            v-if="
                                selected === 'finance' ||
                                selected === 'bl_release' ||
                                car.payments.reversalOpen
                            "
                            :car-id="car.id"
                            :folder-no="car.folderNo"
                            :payments="car.payments"
                            :active="car.lifecycle === 'active'"
                        />
                        <DispatchPanel
                            v-if="selected === 'docs_dispatch' && car.dispatch"
                            :car-id="car.id"
                            :dispatch="car.dispatch"
                            :editable="
                                car.lifecycle === 'active' &&
                                car.stage === 'docs_dispatch'
                            "
                            :active="car.lifecycle === 'active'"
                            @record="dispatchOpen = true"
                        />
                        <InspectionFailurePanel
                            v-if="
                                selected === 'insp_ship' &&
                                car.inspectionFailure
                            "
                            :car-id="car.id"
                            :failure="car.inspectionFailure"
                            :has-invoice="
                                car.documents.files.some(
                                    (file) => file.type === 'repair_invoice',
                                )
                            "
                            :editable="
                                car.lifecycle === 'active' &&
                                car.stage === 'insp_ship'
                            "
                            @sell="saleOpen = true"
                        />
                        <InlandPanel
                            v-if="selected === 'inland' && car.inland"
                            :car-id="car.id"
                            :inland="car.inland"
                            :editable="
                                car.lifecycle === 'active' &&
                                car.stage === 'inland'
                            "
                            @another="anotherOpen = true"
                        />
                        <StageWorkFields
                            :car-id="car.id"
                            :stage="selected"
                            :fields="car.fields[selected] ?? []"
                            :report="selectedReport"
                            :japan-side-complete="car.japanSideComplete"
                        />
                    </template>
                    <DocumentsTab
                        v-else-if="tab === 'documents'"
                        :documents="car.documents"
                        :editable="car.lifecycle === 'active'"
                        :ec-expiry="car.ecExpiry"
                    />
                    <ChatTab
                        v-else-if="tab === 'chat'"
                        :car-id="car.id"
                        :chat="car.comments"
                    />
                    <ActivityTab v-else-if="tab === 'activity'" :car="car" />
                    <CarDetailsTab
                        v-else-if="tab === 'details'"
                        :car="car"
                        @edit-identity="editOpen = true"
                    />
                </div>
            </DialogContent>
        </DialogPortal>
    </DialogRoot>

    <EditIdentityDialog v-if="car" v-model:open="editOpen" :car="car" />
    <CompleteStageDialog v-if="car" v-model:open="completeOpen" :car="car" />
    <DocumentDialogs
        v-if="car"
        :car-id="car.id"
        :folder-no="car.folderNo"
        :documents="car.documents"
        :editable="car.lifecycle === 'active'"
    />
    <BlueprintDialog v-if="car" v-model:open="blueprintOpen" :car="car" />
    <ReopenDialog
        v-if="car?.closing.reopen.stage"
        v-model:open="reopenOpen"
        :car-id="car.id"
        :stage="car.closing.reopen.stage"
    />
    <CancelCarDialog
        v-if="car"
        v-model:open="cancelOpen"
        :car-id="car.id"
        :folder-no="car.folderNo"
        :reasons="car.closing.cancelReasons"
        @cancelled="closeCar"
    />
    <RecordDispatchDialog
        v-if="car?.dispatch"
        v-model:open="dispatchOpen"
        :car-id="car.id"
        :dispatch="car.dispatch"
    />
    <PaymentDialog
        v-if="car"
        v-model:open="paymentOpen"
        :car-id="car.id"
        :payment="payment"
    />
    <ReauctionSaleDialog
        v-if="car?.inspectionFailure"
        v-model:open="saleOpen"
        :car-id="car.id"
        :folder-no="car.folderNo"
        :failure="car.inspectionFailure"
    />
    <InlandAnotherDialog
        v-if="car?.inland"
        v-model:open="anotherOpen"
        :car-id="car.id"
        :inland="car.inland"
    />

    <!-- Minimised: a chip bottom right (design `.dock`). -->
    <button
        v-if="car && minimized"
        type="button"
        class="fixed right-5 bottom-[76px] z-[41] flex items-center gap-2 rounded-xl border border-line-2 bg-surface px-3 py-[9px] text-ink shadow-lg"
        data-test="drawer-dock"
        @click="minimized = false"
    >
        <CarIcon class="size-4" />
        <b class="font-mono">{{ car.folderNo }}</b>
        {{ t(`stages.${car.stage}`) }}
        <span class="text-[11.5px] text-ink-2">{{ t('drawer.restore') }}</span>
    </button>
</template>
