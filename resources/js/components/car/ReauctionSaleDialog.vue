<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { computed, reactive, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import InspectionController from '@/actions/App/Http/Controllers/InspectionController';
import MoneyInput from '@/components/flow/MoneyInput.vue';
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
import { formatMoney } from '@/lib/carDrawer';
import { japanToday } from '@/lib/inland';
import type { InspectionFailureData } from '@/lib/inspection';
import type { Money } from '@/lib/stageWork';

/**
 * Record the re-auction sale: a local sale (buyer or dealer) or an
 * auction site sale (site and lot), the price and the date. Flow then
 * shows the profit or loss, and the car leaves the flow as Partially
 * Completed.
 */
const props = defineProps<{
    carId: number;
    folderNo: string;
    failure: InspectionFailureData;
}>();
const open = defineModel<boolean>('open', { required: true });

const { t, locale } = useI18n();

type Method = 'local_sale' | 'auction_site_sale';

const form = reactive({
    method: 'auction_site_sale' as Method,
    buyerName: '',
    dealerId: null as number | null,
    auctionSiteId: null as number | null,
    lotNo: '',
    price: { amount: '', currency: 'JPY' } as Money,
    saleDate: japanToday(),
});
const processing = ref(false);
const errors = ref<Record<string, string>>({});

watch(open, (value) => {
    if (value) {
        errors.value = {};
        form.price.currency =
            props.failure.reauction?.purchasePrice?.currency ?? 'JPY';
    }
});

const methods = computed(() => [
    {
        value: 'auction_site_sale' as const,
        label: t('inspection.sale.methods.auction_site_sale'),
    },
    {
        value: 'local_sale' as const,
        label: t('inspection.sale.methods.local_sale'),
    },
]);

// Preview of the profit or loss, same currency only (as the server works it out).
const preview = computed(() => {
    const purchase = props.failure.reauction?.purchasePrice;

    if (
        !purchase ||
        form.price.amount === '' ||
        purchase.currency !== form.price.currency
    ) {
        return null;
    }

    return formatMoney(
        Number(form.price.amount) - Number(purchase.amount),
        form.price.currency,
        locale.value,
    );
});

const ready = computed(
    () =>
        form.price.amount !== '' &&
        form.saleDate !== '' &&
        (form.method === 'local_sale'
            ? form.buyerName.trim() !== '' || form.dealerId !== null
            : form.auctionSiteId !== null),
);

function save(): void {
    errors.value = {};
    processing.value = true;

    router.post(
        InspectionController.sell.url({ car: props.carId }),
        {
            sale_method: form.method,
            buyer_name:
                form.method === 'local_sale' ? form.buyerName || null : null,
            dealer_id: form.method === 'local_sale' ? form.dealerId : null,
            auction_site_id:
                form.method === 'auction_site_sale' ? form.auctionSiteId : null,
            lot_no:
                form.method === 'auction_site_sale' ? form.lotNo || null : null,
            sale_price: form.price,
            sale_date: form.saleDate,
        },
        {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => (open.value = false),
            onError: (e) => (errors.value = e),
            onFinish: () => (processing.value = false),
        },
    );
}

const control =
    'h-9 w-full rounded-[9px] border border-line-2 bg-surface px-[11px] text-sm';
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent data-test="reauction-sale-dialog">
            <DialogHeader>
                <DialogTitle>{{
                    t('inspection.sale.title', { folder: folderNo })
                }}</DialogTitle>
                <DialogDescription>{{
                    t('inspection.sale.note')
                }}</DialogDescription>
            </DialogHeader>

            <div class="flex flex-col gap-3">
                <SegmentedControl
                    v-model="form.method"
                    :options="methods"
                    :label="t('inspection.sale.method')"
                    class="self-start"
                />

                <template v-if="form.method === 'local_sale'">
                    <div class="flex flex-col gap-[5px]">
                        <label
                            for="sale-buyer"
                            class="text-[12.5px] font-semibold text-ink-2"
                            >{{ t('inspection.sale.buyer') }}</label
                        >
                        <Input id="sale-buyer" v-model="form.buyerName" />
                    </div>
                    <div class="flex flex-col gap-[5px]">
                        <label
                            for="sale-dealer"
                            class="text-[12.5px] font-semibold text-ink-2"
                            >{{ t('inspection.sale.dealer') }}</label
                        >
                        <select
                            id="sale-dealer"
                            v-model="form.dealerId"
                            :class="control"
                        >
                            <option :value="null">
                                {{ t('stageWork.choose') }}
                            </option>
                            <option
                                v-for="dealer in failure.dealers"
                                :key="dealer.id"
                                :value="dealer.id"
                            >
                                {{ dealer.name }}
                            </option>
                        </select>
                    </div>
                </template>
                <div v-else class="grid grid-cols-2 gap-3">
                    <div class="flex flex-col gap-[5px]">
                        <label
                            for="sale-site"
                            class="text-[12.5px] font-semibold text-ink-2"
                            >{{ t('inspection.sale.auctionSite') }}</label
                        >
                        <select
                            id="sale-site"
                            v-model="form.auctionSiteId"
                            :class="control"
                        >
                            <option :value="null">
                                {{ t('stageWork.choose') }}
                            </option>
                            <option
                                v-for="site in failure.auctionSites"
                                :key="site.id"
                                :value="site.id"
                            >
                                {{ site.name }}
                            </option>
                        </select>
                    </div>
                    <div class="flex flex-col gap-[5px]">
                        <label
                            for="sale-lot"
                            class="text-[12.5px] font-semibold text-ink-2"
                            >{{ t('inspection.sale.lotNo') }}</label
                        >
                        <Input id="sale-lot" v-model="form.lotNo" />
                    </div>
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div class="flex flex-col gap-[5px]">
                        <label
                            for="sale-price"
                            class="text-[12.5px] font-semibold text-ink-2"
                            >{{ t('inspection.sale.salePrice') }}</label
                        >
                        <MoneyInput id="sale-price" v-model="form.price" />
                    </div>
                    <div class="flex flex-col gap-[5px]">
                        <label
                            for="sale-date"
                            class="text-[12.5px] font-semibold text-ink-2"
                            >{{ t('inspection.sale.saleDate') }}</label
                        >
                        <Input
                            id="sale-date"
                            v-model="form.saleDate"
                            type="date"
                            :max="japanToday()"
                        />
                    </div>
                </div>

                <p
                    class="rounded-xl bg-surface-2 px-3.5 py-2.5 text-[12.5px] text-ink-2"
                    data-test="sale-preview"
                >
                    <template v-if="preview">{{
                        t('inspection.sale.preview', { amount: preview })
                    }}</template>
                    <template v-else>{{
                        t('inspection.sale.previewNone')
                    }}</template>
                </p>

                <p
                    v-for="(message, key) in errors"
                    :key="key"
                    role="alert"
                    class="text-[12.5px] text-bad"
                >
                    {{ message }}
                </p>
            </div>

            <DialogFooter class="gap-2">
                <Button variant="secondary" @click="open = false">{{
                    t('inland.cancel')
                }}</Button>
                <Button
                    :disabled="processing || !ready"
                    data-test="sale-save"
                    @click="save"
                >
                    <Spinner v-if="processing" />
                    {{ t('inspection.sale.save') }}
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
