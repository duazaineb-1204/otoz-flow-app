<script setup lang="ts">
import { Settings } from 'lucide-vue-next';
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import { Button } from '@/components/ui/button';
import { formatMoney } from '@/lib/carDrawer';
import type { CarDetails } from '@/types';

/**
 * Details (design `detailsTab()`): the car's record as a key-value list,
 * with Edit identity while the car is active.
 */
const props = defineProps<{ car: CarDetails }>();
const emit = defineEmits<{ editIdentity: [] }>();

const { t, te, locale } = useI18n();

const editable = computed(() => props.car.lifecycle === 'active');
const dash = computed(() => t('drawer.details.notSet'));

const carLine = computed(() => {
    const v = props.car.vehicle;
    const parts = [
        [v.year, v.make, v.model].filter(Boolean).join(' '),
        v.exteriorColour,
        v.mileageKm !== null
            ? t('drawer.details.km', {
                  km: v.mileageKm.toLocaleString(
                      locale.value === 'ja' ? 'ja-JP' : 'en-US',
                  ),
              })
            : null,
    ];

    return parts.filter(Boolean).join(' · ') || dash.value;
});

const bought = computed(() => {
    const p = props.car.purchase;

    return [
        p.auctionSite,
        p.lotNo ? t('drawer.details.lot', { lot: p.lotNo }) : null,
        formatMoney(p.price, p.currency, locale.value),
    ]
        .filter(Boolean)
        .join(' · ');
});

const salePrice = computed(() =>
    formatMoney(
        props.car.purchase.salePrice,
        props.car.purchase.saleCurrency,
        locale.value,
    ),
);

const destination = computed(
    () =>
        [props.car.destination.port, props.car.destination.country]
            .filter(Boolean)
            .join(', ') || dash.value,
);

const inspection = computed(() => {
    if (!props.car.inspection.required) {
        return t('drawer.details.inspectionNo');
    }

    return props.car.inspection.reason === 'override'
        ? t('drawer.details.inspectionOverride')
        : t('drawer.details.inspectionCountry');
});

const accessories = computed(() =>
    props.car.accessories.length
        ? props.car.accessories
              .map((key) =>
                  te(`addCar.accessories.${key}`)
                      ? t(`addCar.accessories.${key}`)
                      : key,
              )
              .join(', ')
        : t('drawer.details.none'),
);

const purchaseSource = computed(() =>
    props.car.purchase.source
        ? t(`addCar.options.${props.car.purchase.source}`)
        : dash.value,
);
</script>

<template>
    <section class="rounded-2xl bg-surface shadow-card" data-test="details-tab">
        <div class="flex items-center gap-2.5 px-4 pt-3.5 pb-2.5">
            <h2 class="text-base font-[650]">
                {{ t('drawer.details.title') }}
            </h2>
            <span class="flex-1" />
            <Button
                v-if="editable"
                size="sm"
                variant="outline"
                data-test="edit-identity"
                @click="emit('editIdentity')"
            >
                <Settings class="size-3.5" />{{
                    t('drawer.details.editIdentity')
                }}
            </Button>
        </div>
        <dl
            class="grid grid-cols-[140px_1fr] gap-x-3 gap-y-2 px-4 pb-4 text-[13px] max-[820px]:grid-cols-[110px_1fr] [&_dd]:m-0 [&_dt]:text-ink-3"
        >
            <dt>{{ t('drawer.details.folderNo') }}</dt>
            <dd class="font-mono">{{ car.folderNo }}</dd>
            <dt>{{ t('drawer.details.carId') }}</dt>
            <dd class="font-mono">ZT-{{ car.id }}</dd>
            <dt>{{ t('drawer.details.referenceNo') }}</dt>
            <dd class="font-mono">{{ car.referenceNo }}</dd>
            <dt>{{ t('drawer.details.chassisNo') }}</dt>
            <dd class="font-mono">{{ car.chassisNo }}</dd>
            <dt>{{ t('drawer.details.car') }}</dt>
            <dd>{{ carLine }}</dd>
            <dt>{{ t('drawer.details.purchaseDate') }}</dt>
            <dd>{{ car.purchase.date ?? dash }}</dd>
            <dt>{{ t('drawer.details.bought') }}</dt>
            <dd>{{ bought }}</dd>
            <dt>{{ t('drawer.details.salePrice') }}</dt>
            <dd>
                {{ salePrice ?? t('drawer.details.notEntered') }}
                <span class="text-[11.5px] text-ink-3">{{
                    t('drawer.details.noConversion')
                }}</span>
            </dd>
            <dt>{{ t('drawer.details.destination') }}</dt>
            <dd>
                {{ destination }}
                <button
                    v-if="editable"
                    type="button"
                    class="ml-1 text-[var(--accent-blue)] underline underline-offset-2"
                    @click="emit('editIdentity')"
                >
                    {{ t('drawer.details.change') }}
                </button>
            </dd>
            <dt>{{ t('drawer.details.dealer') }}</dt>
            <dd>{{ car.dealer ?? dash }}</dd>
            <dt>{{ t('drawer.details.purchaseSource') }}</dt>
            <dd>{{ purchaseSource }}</dd>
            <dt>{{ t('drawer.details.inspection') }}</dt>
            <dd data-test="details-inspection">{{ inspection }}</dd>
            <dt>{{ t('drawer.details.accessories') }}</dt>
            <dd>{{ accessories }}</dd>
            <dt>{{ t('drawer.details.logistics') }}</dt>
            <dd>
                {{
                    [
                        car.logistics.loadPort,
                        car.logistics.yard,
                        car.logistics.shippingAgent,
                    ]
                        .filter(Boolean)
                        .join(' · ') || dash
                }}
            </dd>
            <dt>{{ t('drawer.details.owner') }}</dt>
            <dd>{{ car.owner?.name ?? t('drawer.noOwner') }}</dd>
        </dl>
    </section>
</template>
