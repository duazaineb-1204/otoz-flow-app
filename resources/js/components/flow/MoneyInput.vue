<script setup lang="ts">
import { Input } from '@/components/ui/input';
import type { Money } from '@/lib/stageWork';

/**
 * An amount and its currency (config flow.currencies). Emits `change`
 * when either is changed, for forms that save field by field.
 */
defineProps<{ id: string; disabled?: boolean; invalid?: boolean }>();

const emit = defineEmits<{ change: [] }>();

const model = defineModel<Money>({ required: true });
</script>

<template>
    <div class="flex gap-2">
        <Input
            :id="id"
            v-model="model.amount"
            type="number"
            min="0"
            step="any"
            class="flex-1 tabular-nums"
            :class="invalid ? 'border-bad' : 'border-line-2'"
            :disabled="disabled"
            @change="emit('change')"
        />
        <select
            v-model="model.currency"
            :aria-label="`${id} currency`"
            class="h-9 w-[88px] rounded-[9px] border border-line-2 bg-surface px-[11px] text-sm disabled:cursor-not-allowed disabled:opacity-60"
            :disabled="disabled"
            @change="emit('change')"
        >
            <option
                v-for="code in ['JPY', 'USD', 'EUR', 'GBP']"
                :key="code"
                :value="code"
            >
                {{ code }}
            </option>
        </select>
    </div>
</template>
