<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { Plus, ScanLine } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import CarController from '@/actions/App/Http/Controllers/CarController';
import InputError from '@/components/InputError.vue';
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
import { useAddCar } from '@/composables/useAddCar';
import {
    ADD_CAR_REQUIRED,
    ADD_CAR_SECTIONS,
    sectionsWithErrors,
} from '@/lib/addCarSections';

/**
 * Add Car (design `addCarModal`): a wide dialog with 7 sections on the
 * left. Every section stays in the form, so all values are sent together;
 * after a failed save the first section with an error opens.
 */
type Option = { value: number | string; label: string };
type Options = {
    nextFolderNo: string;
    makes: Option[];
    models: {
        id: number;
        make_id: number;
        name: string;
        model_code: string | null;
    }[];
    countries: { id: number; name: string; inspection_required: boolean }[];
    dealers: Option[];
    auctionSites: Option[];
    shippingAgents: Option[];
    yards: Option[];
    loadPorts: Option[];
    currencies: string[];
    defaultCurrency: string;
    purchaseSources: Option[];
    fuelTypes: Option[];
    transmissions: Option[];
    steering: Option[];
    drive: Option[];
    accessories: Option[];
};

const { t, te } = useI18n();
const { isOpen, setOpen } = useAddCar();

const options = ref<Options | null>(null);
const loadFailed = ref(false);
const section = ref('essentials');

const blank = {
    folder_no: '',
    reference_no: '',
    purchase_date: '',
    make_id: '' as number | '',
    car_model_id: '' as number | '',
    chassis_no: '',
    purchase_source: '',
    purchase_price: '',
    purchase_currency: 'JPY',
    sale_price: '',
    sale_currency: '',
    auction_site_id: '',
    lot_no: '',
    pos_no: '',
    destination_country_id: '' as number | '',
    dealer_id: '',
    import_rule: '',
    registration_year: '',
    manufacture_month: '',
    mileage_km: '',
    model_code: '',
    engine_cc: '',
    fuel_type: '',
    transmission: '',
    steering: '',
    drive: '',
    exterior_colour: '',
    interior_colour: '',
    doors: '',
    seats: '',
    shipping_agent_id: '',
    yard_id: '',
    load_port_id: '',
    accessories: [] as string[],
    inspection_override: false,
    has_shaken: false,
};

const form = useForm({ ...blank });

async function load(): Promise<void> {
    loadFailed.value = false;
    options.value = null;

    try {
        const response = await fetch(CarController.create.url(), {
            headers: { Accept: 'application/json' },
        });

        if (!response.ok) {
            throw new Error(String(response.status));
        }

        options.value = (await response.json()) as Options;
        form.defaults({
            ...blank,
            folder_no: options.value.nextFolderNo,
            purchase_currency: options.value.defaultCurrency,
        });
        form.reset();
        form.clearErrors();
        section.value = 'essentials';
    } catch {
        loadFailed.value = true;
    }
}

watch(isOpen, (open) => open && load());

// Models of the chosen make; picking one fills the model code if empty.
const models = computed(
    () => options.value?.models.filter((m) => m.make_id === form.make_id) ?? [],
);

watch(
    () => form.make_id,
    () => {
        if (!models.value.some((m) => m.id === form.car_model_id)) {
            form.car_model_id = '';
        }
    },
);

watch(
    () => form.car_model_id,
    (id) => {
        const model = models.value.find((m) => m.id === id);

        if (model?.model_code && !form.model_code) {
            form.model_code = model.model_code;
        }
    },
);

const country = computed(() =>
    options.value?.countries.find((c) => c.id === form.destination_country_id),
);

const inspectionHint = computed(() => {
    if (form.inspection_override) {
        return t('addCar.hints.inspectionOverride');
    }

    if (!country.value) {
        return null;
    }

    return country.value.inspection_required
        ? t('addCar.hints.inspectionRequired', { country: country.value.name })
        : t('addCar.hints.inspectionNotRequired', {
              country: country.value.name,
          });
});

// Errors by a field name built at run time (the loops over fields).
const err = (field: string) =>
    (form.errors as Record<string, string | undefined>)[field];

const errorSections = computed(() => sectionsWithErrors(form.errors));

function submit(): void {
    form.post(CarController.store.url(), {
        preserveScroll: true,
        onSuccess: () => {
            setOpen(false);
            form.reset();
        },
        onError: (errors) => {
            section.value = sectionsWithErrors(errors)[0] ?? section.value;
        },
    });
}

const label = (field: string) =>
    t(`addCar.fields.${field}`) +
    (ADD_CAR_REQUIRED.includes(field) ? ' *' : '');

const optionLabel = (option: Option) =>
    te(`addCar.options.${option.value}`)
        ? t(`addCar.options.${option.value}`)
        : option.label;

const months = Array.from({ length: 12 }, (_, i) => ({
    value: i + 1,
    label: String(i + 1).padStart(2, '0'),
}));

const selectClass =
    'h-9 w-full rounded-[9px] border border-line-2 bg-surface px-[11px] text-sm aria-invalid:border-bad';
</script>

<template>
    <Dialog :open="isOpen" @update:open="setOpen">
        <DialogContent class="max-h-[92vh] overflow-y-auto sm:max-w-[980px]">
            <DialogHeader>
                <DialogTitle>{{ t('addCar.title') }}</DialogTitle>
                <DialogDescription>{{ t('addCar.footer') }}</DialogDescription>
            </DialogHeader>

            <p v-if="loadFailed" class="rounded-xl bg-bad-bg p-3 text-bad">
                {{ t('addCar.loadFailed') }}
            </p>
            <p v-else-if="!options" class="flex items-center gap-2 text-ink-2">
                <Spinner />{{ t('addCar.loading') }}
            </p>

            <form
                v-else
                id="add-car-form"
                class="grid grid-cols-[220px_1fr] gap-4 max-[820px]:grid-cols-1"
                novalidate
                @submit.prevent="submit"
            >
                <nav
                    :aria-label="t('addCar.sectionsLabel')"
                    class="flex flex-col gap-0.5 max-[820px]:flex-row max-[820px]:overflow-x-auto"
                >
                    <button
                        type="button"
                        disabled
                        :title="t('shell.comingSoon')"
                        class="mb-2 flex cursor-not-allowed items-center gap-2 rounded-xl bg-info-bg px-3 py-2.5 text-left text-[12.5px] font-bold opacity-60 max-[820px]:hidden"
                    >
                        <ScanLine class="size-4" />{{
                            t('addCar.fromDocument')
                        }}
                    </button>
                    <button
                        v-for="(item, index) in ADD_CAR_SECTIONS"
                        :key="item.key"
                        type="button"
                        :aria-current="section === item.key"
                        class="flex items-center gap-2 rounded-lg px-2.5 py-[7px] text-left font-[550] whitespace-nowrap text-ink-2 aria-[current=true]:bg-navy-soft aria-[current=true]:text-navy"
                        :data-test="`section-${item.key}`"
                        @click="section = item.key"
                    >
                        <span class="text-ink-3 tabular-nums">{{
                            index + 1
                        }}</span>
                        {{ t(`addCar.sections.${item.key}`) }}
                        <span
                            v-if="errorSections.includes(item.key)"
                            class="size-2 rounded-full bg-bad"
                            :aria-label="t('addCar.fixErrors')"
                        />
                        <span
                            class="ml-auto text-[11.5px] text-ink-3 max-[820px]:hidden"
                            >{{
                                item.required
                                    ? t('addCar.required')
                                    : t('addCar.optional')
                            }}</span
                        >
                    </button>
                </nav>

                <div class="min-w-0">
                    <!-- Essentials -->
                    <div
                        v-show="section === 'essentials'"
                        class="grid grid-cols-2 gap-x-4 gap-y-3 max-[820px]:grid-cols-1"
                    >
                        <div class="grid gap-1.5">
                            <label
                                for="ac-folder_no"
                                class="text-[12.5px] font-semibold text-ink-2"
                                >{{ label('folder_no') }}</label
                            >
                            <Input
                                id="ac-folder_no"
                                v-model="form.folder_no"
                                class="font-mono"
                                :aria-invalid="!!form.errors.folder_no"
                            />
                            <span class="text-[11.5px] text-ink-3">{{
                                t('addCar.hints.folder_no')
                            }}</span>
                            <InputError :message="form.errors.folder_no" />
                        </div>
                        <div class="grid gap-1.5">
                            <label
                                for="ac-reference_no"
                                class="text-[12.5px] font-semibold text-ink-2"
                                >{{ label('reference_no') }}</label
                            >
                            <Input
                                id="ac-reference_no"
                                v-model="form.reference_no"
                                :aria-invalid="!!form.errors.reference_no"
                            />
                            <InputError :message="form.errors.reference_no" />
                        </div>
                        <div class="grid gap-1.5">
                            <label
                                for="ac-purchase_date"
                                class="text-[12.5px] font-semibold text-ink-2"
                                >{{ label('purchase_date') }}</label
                            >
                            <Input
                                id="ac-purchase_date"
                                v-model="form.purchase_date"
                                type="date"
                                :aria-invalid="!!form.errors.purchase_date"
                            />
                            <InputError :message="form.errors.purchase_date" />
                        </div>
                        <div class="grid gap-1.5">
                            <label
                                for="ac-make_id"
                                class="text-[12.5px] font-semibold text-ink-2"
                                >{{ label('make_id') }}</label
                            >
                            <select
                                id="ac-make_id"
                                v-model="form.make_id"
                                :class="selectClass"
                                :aria-invalid="!!form.errors.make_id"
                            >
                                <option value="">
                                    {{ t('addCar.choose') }}
                                </option>
                                <option
                                    v-for="o in options.makes"
                                    :key="o.value"
                                    :value="o.value"
                                >
                                    {{ o.label }}
                                </option>
                            </select>
                            <InputError :message="form.errors.make_id" />
                        </div>
                        <div class="grid gap-1.5">
                            <label
                                for="ac-car_model_id"
                                class="text-[12.5px] font-semibold text-ink-2"
                                >{{ label('car_model_id') }}</label
                            >
                            <select
                                id="ac-car_model_id"
                                v-model="form.car_model_id"
                                :class="selectClass"
                                :disabled="!form.make_id"
                                :aria-invalid="!!form.errors.car_model_id"
                            >
                                <option value="">
                                    {{ t('addCar.choose') }}
                                </option>
                                <option
                                    v-for="m in models"
                                    :key="m.id"
                                    :value="m.id"
                                >
                                    {{ m.name }}
                                </option>
                            </select>
                            <InputError :message="form.errors.car_model_id" />
                        </div>
                        <div class="grid gap-1.5">
                            <label
                                for="ac-chassis_no"
                                class="text-[12.5px] font-semibold text-ink-2"
                                >{{ label('chassis_no') }}</label
                            >
                            <Input
                                id="ac-chassis_no"
                                v-model="form.chassis_no"
                                class="font-mono"
                                :aria-invalid="!!form.errors.chassis_no"
                            />
                            <span class="text-[11.5px] text-ink-3">{{
                                t('addCar.hints.chassis_no')
                            }}</span>
                            <InputError :message="form.errors.chassis_no" />
                        </div>
                    </div>

                    <!-- Purchase -->
                    <div
                        v-show="section === 'purchase'"
                        class="grid grid-cols-2 gap-x-4 gap-y-3 max-[820px]:grid-cols-1"
                    >
                        <div class="grid gap-1.5">
                            <label
                                for="ac-purchase_source"
                                class="text-[12.5px] font-semibold text-ink-2"
                                >{{ label('purchase_source') }}</label
                            >
                            <select
                                id="ac-purchase_source"
                                v-model="form.purchase_source"
                                :class="selectClass"
                            >
                                <option value="">
                                    {{ t('addCar.choose') }}
                                </option>
                                <option
                                    v-for="o in options.purchaseSources"
                                    :key="o.value"
                                    :value="o.value"
                                >
                                    {{ optionLabel(o) }}
                                </option>
                            </select>
                            <InputError
                                :message="form.errors.purchase_source"
                            />
                        </div>
                        <div class="grid gap-1.5">
                            <label
                                for="ac-auction_site_id"
                                class="text-[12.5px] font-semibold text-ink-2"
                                >{{ label('auction_site_id') }}</label
                            >
                            <select
                                id="ac-auction_site_id"
                                v-model="form.auction_site_id"
                                :class="selectClass"
                            >
                                <option value="">
                                    {{ t('addCar.choose') }}
                                </option>
                                <option
                                    v-for="o in options.auctionSites"
                                    :key="o.value"
                                    :value="o.value"
                                >
                                    {{ o.label }}
                                </option>
                            </select>
                            <InputError
                                :message="form.errors.auction_site_id"
                            />
                        </div>
                        <div class="grid gap-1.5">
                            <label
                                for="ac-purchase_price"
                                class="text-[12.5px] font-semibold text-ink-2"
                                >{{ label('purchase_price') }}</label
                            >
                            <Input
                                id="ac-purchase_price"
                                v-model="form.purchase_price"
                                type="number"
                                min="0"
                                step="any"
                                class="tabular-nums"
                                :aria-invalid="!!form.errors.purchase_price"
                            />
                            <InputError :message="form.errors.purchase_price" />
                        </div>
                        <div class="grid gap-1.5">
                            <label
                                for="ac-purchase_currency"
                                class="text-[12.5px] font-semibold text-ink-2"
                                >{{ label('purchase_currency') }}</label
                            >
                            <select
                                id="ac-purchase_currency"
                                v-model="form.purchase_currency"
                                :class="selectClass"
                            >
                                <option
                                    v-for="c in options.currencies"
                                    :key="c"
                                    :value="c"
                                >
                                    {{ c }}
                                </option>
                            </select>
                            <InputError
                                :message="form.errors.purchase_currency"
                            />
                        </div>
                        <div class="grid gap-1.5">
                            <label
                                for="ac-sale_price"
                                class="text-[12.5px] font-semibold text-ink-2"
                                >{{ label('sale_price') }}</label
                            >
                            <Input
                                id="ac-sale_price"
                                v-model="form.sale_price"
                                type="number"
                                min="0"
                                step="any"
                                class="tabular-nums"
                                :aria-invalid="!!form.errors.sale_price"
                            />
                            <span class="text-[11.5px] text-ink-3">{{
                                t('addCar.hints.sale_price')
                            }}</span>
                            <InputError :message="form.errors.sale_price" />
                        </div>
                        <div class="grid gap-1.5">
                            <label
                                for="ac-sale_currency"
                                class="text-[12.5px] font-semibold text-ink-2"
                                >{{ label('sale_currency') }}</label
                            >
                            <select
                                id="ac-sale_currency"
                                v-model="form.sale_currency"
                                :class="selectClass"
                            >
                                <option value="">
                                    {{ form.purchase_currency }}
                                </option>
                                <option
                                    v-for="c in options.currencies"
                                    :key="c"
                                    :value="c"
                                >
                                    {{ c }}
                                </option>
                            </select>
                            <InputError :message="form.errors.sale_currency" />
                        </div>
                        <div class="grid gap-1.5">
                            <label
                                for="ac-lot_no"
                                class="text-[12.5px] font-semibold text-ink-2"
                                >{{ label('lot_no') }}</label
                            >
                            <Input id="ac-lot_no" v-model="form.lot_no" />
                            <InputError :message="form.errors.lot_no" />
                        </div>
                        <div class="grid gap-1.5">
                            <label
                                for="ac-pos_no"
                                class="text-[12.5px] font-semibold text-ink-2"
                                >{{ label('pos_no') }}</label
                            >
                            <Input id="ac-pos_no" v-model="form.pos_no" />
                            <InputError :message="form.errors.pos_no" />
                        </div>
                    </div>

                    <!-- Vehicle -->
                    <div
                        v-show="section === 'vehicle'"
                        class="grid grid-cols-2 gap-x-4 gap-y-3 max-[820px]:grid-cols-1"
                    >
                        <div class="grid gap-1.5">
                            <label
                                for="ac-destination_country_id"
                                class="text-[12.5px] font-semibold text-ink-2"
                                >{{ label('destination_country_id') }}</label
                            >
                            <select
                                id="ac-destination_country_id"
                                v-model="form.destination_country_id"
                                :class="selectClass"
                            >
                                <option value="">
                                    {{ t('addCar.choose') }}
                                </option>
                                <option
                                    v-for="c in options.countries"
                                    :key="c.id"
                                    :value="c.id"
                                >
                                    {{ c.name }}
                                </option>
                            </select>
                            <span
                                v-if="inspectionHint"
                                class="text-[11.5px] text-ink-3"
                                data-test="inspection-hint"
                                >{{ inspectionHint }}</span
                            >
                            <InputError
                                :message="form.errors.destination_country_id"
                            />
                        </div>
                        <div class="grid gap-1.5">
                            <label
                                for="ac-dealer_id"
                                class="text-[12.5px] font-semibold text-ink-2"
                                >{{ label('dealer_id') }}</label
                            >
                            <select
                                id="ac-dealer_id"
                                v-model="form.dealer_id"
                                :class="selectClass"
                            >
                                <option value="">
                                    {{ t('addCar.choose') }}
                                </option>
                                <option
                                    v-for="o in options.dealers"
                                    :key="o.value"
                                    :value="o.value"
                                >
                                    {{ o.label }}
                                </option>
                            </select>
                            <InputError :message="form.errors.dealer_id" />
                        </div>
                        <div class="grid gap-1.5">
                            <label
                                for="ac-import_rule"
                                class="text-[12.5px] font-semibold text-ink-2"
                                >{{ label('import_rule') }}</label
                            >
                            <select
                                id="ac-import_rule"
                                v-model="form.import_rule"
                                :class="selectClass"
                            >
                                <option value="">
                                    {{ t('addCar.choose') }}
                                </option>
                                <option value="verified">
                                    {{ t('addCar.options.verified') }}
                                </option>
                                <option value="pending">
                                    {{ t('addCar.options.pending') }}
                                </option>
                            </select>
                            <InputError :message="form.errors.import_rule" />
                        </div>
                        <div class="grid gap-1.5">
                            <label
                                for="ac-registration_year"
                                class="text-[12.5px] font-semibold text-ink-2"
                                >{{ label('registration_year') }}</label
                            >
                            <Input
                                id="ac-registration_year"
                                v-model="form.registration_year"
                                type="number"
                                min="1950"
                                class="tabular-nums"
                            />
                            <InputError
                                :message="form.errors.registration_year"
                            />
                        </div>
                        <div class="grid gap-1.5">
                            <label
                                for="ac-manufacture_month"
                                class="text-[12.5px] font-semibold text-ink-2"
                                >{{ label('manufacture_month') }}</label
                            >
                            <select
                                id="ac-manufacture_month"
                                v-model="form.manufacture_month"
                                :class="selectClass"
                            >
                                <option value="">
                                    {{ t('addCar.choose') }}
                                </option>
                                <option
                                    v-for="m in months"
                                    :key="m.value"
                                    :value="m.value"
                                >
                                    {{ m.label }}
                                </option>
                            </select>
                            <InputError
                                :message="form.errors.manufacture_month"
                            />
                        </div>
                        <div class="grid gap-1.5">
                            <label
                                for="ac-mileage_km"
                                class="text-[12.5px] font-semibold text-ink-2"
                                >{{ label('mileage_km') }}</label
                            >
                            <Input
                                id="ac-mileage_km"
                                v-model="form.mileage_km"
                                type="number"
                                min="0"
                                class="tabular-nums"
                            />
                            <InputError :message="form.errors.mileage_km" />
                        </div>
                    </div>

                    <!-- Specs & appearance -->
                    <div
                        v-show="section === 'specs'"
                        class="grid grid-cols-2 gap-x-4 gap-y-3 max-[820px]:grid-cols-1"
                    >
                        <div class="grid gap-1.5">
                            <label
                                for="ac-model_code"
                                class="text-[12.5px] font-semibold text-ink-2"
                                >{{ label('model_code') }}</label
                            >
                            <Input
                                id="ac-model_code"
                                v-model="form.model_code"
                                class="font-mono"
                            />
                            <InputError :message="form.errors.model_code" />
                        </div>
                        <div class="grid gap-1.5">
                            <label
                                for="ac-engine_cc"
                                class="text-[12.5px] font-semibold text-ink-2"
                                >{{ label('engine_cc') }}</label
                            >
                            <Input
                                id="ac-engine_cc"
                                v-model="form.engine_cc"
                                type="number"
                                min="1"
                                class="tabular-nums"
                            />
                            <InputError :message="form.errors.engine_cc" />
                        </div>
                        <div
                            v-for="[field, list] in [
                                ['fuel_type', options.fuelTypes],
                                ['transmission', options.transmissions],
                                ['steering', options.steering],
                                ['drive', options.drive],
                            ] as [keyof typeof form, Option[]][]"
                            :key="field"
                            class="grid gap-1.5"
                        >
                            <label
                                :for="`ac-${field}`"
                                class="text-[12.5px] font-semibold text-ink-2"
                                >{{ label(field) }}</label
                            >
                            <select
                                :id="`ac-${field}`"
                                v-model="form[field]"
                                :class="selectClass"
                            >
                                <option value="">
                                    {{ t('addCar.choose') }}
                                </option>
                                <option
                                    v-for="o in list"
                                    :key="o.value"
                                    :value="o.value"
                                >
                                    {{ optionLabel(o) }}
                                </option>
                            </select>
                            <InputError :message="err(String(field))" />
                        </div>
                        <div
                            v-for="field in [
                                'exterior_colour',
                                'interior_colour',
                            ] as const"
                            :key="field"
                            class="grid gap-1.5"
                        >
                            <label
                                :for="`ac-${field}`"
                                class="text-[12.5px] font-semibold text-ink-2"
                                >{{ label(field) }}</label
                            >
                            <Input :id="`ac-${field}`" v-model="form[field]" />
                            <InputError :message="form.errors[field]" />
                        </div>
                        <div
                            v-for="field in ['doors', 'seats'] as const"
                            :key="field"
                            class="grid gap-1.5"
                        >
                            <label
                                :for="`ac-${field}`"
                                class="text-[12.5px] font-semibold text-ink-2"
                                >{{ label(field) }}</label
                            >
                            <Input
                                :id="`ac-${field}`"
                                v-model="form[field]"
                                type="number"
                                min="1"
                                class="tabular-nums"
                            />
                            <InputError :message="form.errors[field]" />
                        </div>
                    </div>

                    <!-- Auction & shipping -->
                    <div
                        v-show="section === 'logistics'"
                        class="grid grid-cols-2 gap-x-4 gap-y-3 max-[820px]:grid-cols-1"
                    >
                        <div
                            v-for="[field, list] in [
                                ['shipping_agent_id', options.shippingAgents],
                                ['yard_id', options.yards],
                                ['load_port_id', options.loadPorts],
                            ] as [keyof typeof form, Option[]][]"
                            :key="field"
                            class="grid gap-1.5"
                        >
                            <label
                                :for="`ac-${field}`"
                                class="text-[12.5px] font-semibold text-ink-2"
                                >{{ label(field) }}</label
                            >
                            <select
                                :id="`ac-${field}`"
                                v-model="form[field]"
                                :class="selectClass"
                            >
                                <option value="">
                                    {{ t('addCar.choose') }}
                                </option>
                                <option
                                    v-for="o in list"
                                    :key="o.value"
                                    :value="o.value"
                                >
                                    {{ o.label }}
                                </option>
                            </select>
                            <InputError :message="err(String(field))" />
                        </div>
                    </div>

                    <!-- Accessories -->
                    <div
                        v-show="section === 'accessories'"
                        class="flex flex-col gap-3"
                    >
                        <div
                            class="grid grid-cols-2 gap-2 max-[820px]:grid-cols-1"
                        >
                            <label
                                v-for="o in options.accessories"
                                :key="o.value"
                                class="flex cursor-pointer items-center gap-2.5 text-[12.5px]"
                            >
                                <input
                                    v-model="form.accessories"
                                    type="checkbox"
                                    :value="o.value"
                                    class="size-[17px] accent-navy"
                                />
                                {{
                                    te(`addCar.accessories.${o.value}`)
                                        ? t(`addCar.accessories.${o.value}`)
                                        : o.label
                                }}
                            </label>
                        </div>
                        <p class="text-[11.5px] text-ink-3">
                            {{ t('addCar.hints.accessories') }}
                        </p>
                        <InputError :message="form.errors.accessories" />
                    </div>

                    <!-- Special case -->
                    <div
                        v-show="section === 'special'"
                        class="flex flex-col gap-3"
                    >
                        <label class="flex cursor-pointer items-center gap-2.5">
                            <input
                                v-model="form.inspection_override"
                                type="checkbox"
                                class="size-[17px] accent-navy"
                                data-test="inspection-override"
                            />
                            {{ t('addCar.fields.inspection_override') }}
                        </label>
                        <p
                            v-if="form.inspection_override"
                            class="text-[11.5px] text-ink-3"
                        >
                            {{ t('addCar.hints.inspectionOverride') }}
                        </p>
                        <label class="flex cursor-pointer items-center gap-2.5">
                            <input
                                v-model="form.has_shaken"
                                type="checkbox"
                                class="size-[17px] accent-navy"
                            />
                            {{ t('addCar.fields.has_shaken') }}
                        </label>
                    </div>

                    <p
                        v-if="errorSections.length"
                        role="alert"
                        class="mt-3 rounded-xl bg-bad-bg px-3.5 py-2.5 text-[12.5px] text-bad"
                    >
                        {{ t('addCar.fixErrors') }}
                    </p>
                </div>
            </form>

            <DialogFooter class="gap-2">
                <Button
                    type="button"
                    variant="secondary"
                    @click="setOpen(false)"
                >
                    {{ t('addCar.cancel') }}
                </Button>
                <Button
                    type="submit"
                    form="add-car-form"
                    :disabled="!options || form.processing"
                    data-test="add-car-submit"
                >
                    <Spinner v-if="form.processing" />
                    <Plus v-else class="size-4" />
                    {{ t('addCar.submit') }}
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
