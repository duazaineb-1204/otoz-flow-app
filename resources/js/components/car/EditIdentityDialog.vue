<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { ref, watch } from 'vue';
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
import { Label } from '@/components/ui/label';
import type { CarDetails } from '@/types';

/**
 * Edit identity (design `editid`): folder, reference and chassis numbers and
 * the destination. A new destination re-applies the inspection rule on the
 * server.
 */
const props = defineProps<{ car: CarDetails }>();
const open = defineModel<boolean>('open', { required: true });

const { t } = useI18n();

const countries = ref<{ id: number; name: string }[]>([]);

const form = useForm({
    folder_no: '',
    reference_no: '',
    chassis_no: '',
    destination_country_id: '' as number | '',
});

watch(open, async (isOpen) => {
    if (!isOpen) {
        return;
    }

    form.defaults({
        folder_no: props.car.folderNo,
        reference_no: props.car.referenceNo,
        chassis_no: props.car.chassisNo,
        destination_country_id: props.car.destination.countryId ?? '',
    });
    form.reset();
    form.clearErrors();

    // Active countries, the same list Add Car offers.
    const response = await fetch(CarController.create.url(), {
        headers: { Accept: 'application/json' },
    });

    if (response.ok) {
        countries.value = (await response.json()).countries;
    }
});

function submit(): void {
    form.patch(CarController.updateIdentity.url(props.car.id), {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => (open.value = false),
    });
}

const selectClass =
    'h-9 w-full rounded-[9px] border border-line-2 bg-surface px-[11px] text-sm';
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent>
            <form class="space-y-4" novalidate @submit.prevent="submit">
                <DialogHeader>
                    <DialogTitle>{{
                        t('drawer.identity.title', { folder: car.folderNo })
                    }}</DialogTitle>
                    <DialogDescription>{{
                        t('drawer.identity.description')
                    }}</DialogDescription>
                </DialogHeader>

                <div class="grid gap-1.5">
                    <Label for="id-folder_no">{{
                        t('drawer.details.folderNo')
                    }}</Label>
                    <Input
                        id="id-folder_no"
                        v-model="form.folder_no"
                        class="font-mono"
                    />
                    <InputError :message="form.errors.folder_no" />
                </div>
                <div class="grid gap-1.5">
                    <Label for="id-reference_no">{{
                        t('drawer.details.referenceNo')
                    }}</Label>
                    <Input
                        id="id-reference_no"
                        v-model="form.reference_no"
                        class="font-mono"
                    />
                    <InputError :message="form.errors.reference_no" />
                </div>
                <div class="grid gap-1.5">
                    <Label for="id-chassis_no">{{
                        t('drawer.details.chassisNo')
                    }}</Label>
                    <Input
                        id="id-chassis_no"
                        v-model="form.chassis_no"
                        class="font-mono"
                    />
                    <InputError :message="form.errors.chassis_no" />
                </div>
                <div class="grid gap-1.5">
                    <Label for="id-destination">{{
                        t('drawer.details.destination')
                    }}</Label>
                    <select
                        id="id-destination"
                        v-model="form.destination_country_id"
                        :class="selectClass"
                    >
                        <option value="">
                            {{ t('drawer.identity.noCountry') }}
                        </option>
                        <option
                            v-if="
                                car.destination.countryId &&
                                !countries.some(
                                    (c) => c.id === car.destination.countryId,
                                )
                            "
                            :value="car.destination.countryId"
                        >
                            {{ car.destination.country }}
                        </option>
                        <option
                            v-for="c in countries"
                            :key="c.id"
                            :value="c.id"
                        >
                            {{ c.name }}
                        </option>
                    </select>
                    <InputError :message="form.errors.destination_country_id" />
                </div>

                <DialogFooter class="gap-2">
                    <Button
                        type="button"
                        variant="secondary"
                        @click="open = false"
                    >
                        {{ t('drawer.identity.cancel') }}
                    </Button>
                    <Button
                        type="submit"
                        :disabled="form.processing"
                        data-test="save-identity"
                    >
                        {{ t('drawer.identity.save') }}
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
