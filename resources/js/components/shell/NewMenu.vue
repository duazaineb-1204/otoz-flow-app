<script setup lang="ts">
import { Car, ListTodo, Plus, ScanLine } from 'lucide-vue-next';
import { ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { Button } from '@/components/ui/button';
import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from '@/components/ui/popover';
import { useAddCar } from '@/composables/useAddCar';

/**
 * "+ New" (design `newMenu`): Add car, Scan a document, New task. Scan and
 * New task arrive with their features (PLAN.md steps 20 and 32).
 */
const { t } = useI18n();
const { openAddCar } = useAddCar();
const open = ref(false);

function addCar(): void {
    open.value = false;
    openAddCar();
}

const item =
    'flex w-full items-start gap-2.5 rounded-[9px] px-3 py-2.5 text-left text-ink hover:bg-surface-2 focus-visible:bg-surface-2 disabled:cursor-not-allowed disabled:opacity-45 disabled:hover:bg-transparent';
</script>

<template>
    <Popover v-model:open="open">
        <PopoverTrigger as-child>
            <Button data-test="new-menu">
                <Plus class="size-4" />
                <span class="max-[820px]:sr-only">{{
                    t('newMenu.label')
                }}</span>
            </Button>
        </PopoverTrigger>
        <PopoverContent class="w-[290px]" role="menu">
            <button
                type="button"
                role="menuitem"
                :class="item"
                data-test="new-menu-add-car"
                @click="addCar"
            >
                <Car class="mt-0.5 size-[18px] shrink-0" />
                <span>
                    <b class="block">{{ t('newMenu.addCar') }}</b>
                    <span class="text-[11.5px] text-ink-2">{{
                        t('newMenu.addCarHint')
                    }}</span>
                    <kbd class="mt-1 block font-mono text-[11px] text-ink-3">{{
                        t('newMenu.shortcut')
                    }}</kbd>
                </span>
            </button>
            <button
                type="button"
                role="menuitem"
                disabled
                :title="t('shell.comingSoon')"
                :class="item"
            >
                <ScanLine class="mt-0.5 size-[18px] shrink-0" />
                <span>
                    <b class="block">{{ t('newMenu.scan') }}</b>
                    <span class="text-[11.5px] text-ink-2">{{
                        t('newMenu.scanHint')
                    }}</span>
                </span>
            </button>
            <button
                type="button"
                role="menuitem"
                disabled
                :title="t('shell.comingSoon')"
                :class="item"
            >
                <ListTodo class="mt-0.5 size-[18px] shrink-0" />
                <span>
                    <b class="block">{{ t('newMenu.task') }}</b>
                    <span class="text-[11.5px] text-ink-2">{{
                        t('newMenu.taskHint')
                    }}</span>
                </span>
            </button>
        </PopoverContent>
    </Popover>
</template>
