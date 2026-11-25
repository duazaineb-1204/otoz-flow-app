<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import { Plus, Search } from 'lucide-vue-next';
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import LookupController from '@/actions/App/Http/Controllers/Settings/LookupController';
import Pill from '@/components/flow/Pill.vue';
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
import { useToast } from '@/composables/useToast';

defineOptions({ inheritAttrs: false });

/**
 * Account > Lists (admins): the reference lists cars pick from. The fields
 * of each list come from the server (LookupRegistry).
 */
type Field = {
    name: string;
    type: 'text' | 'email' | 'boolean' | 'select';
    required: boolean;
};

type Option = { value: number | string; label: string; active: boolean };

type Entry = {
    id: number;
    is_active: boolean;
    [field: string]: unknown;
};

const props = defineProps<{
    lists: { key: string; count: number }[];
    list: string;
    fields: Field[];
    options: Record<string, Option[]>;
    entries: Entry[];
}>();

const { t, te } = useI18n();
const { show } = useToast();

const query = ref('');

const visible = computed(() => {
    const q = query.value.trim().toLowerCase();

    if (q === '') {
        return props.entries;
    }

    return props.entries.filter((entry) =>
        props.fields.some((field) =>
            display(field, entry[field.name]).toLowerCase().includes(q),
        ),
    );
});

function optionLabel(value: string): string {
    return te(`lists.options.${value}`) ? t(`lists.options.${value}`) : value;
}

function display(field: Field, value: unknown): string {
    if (field.type === 'boolean') {
        return value ? t('lists.yes') : t('lists.no');
    }

    if (value === null || value === undefined || value === '') {
        return t('lists.none');
    }

    if (field.type === 'select') {
        const option = props.options[field.name]?.find(
            (o) => o.value === value,
        );

        return option ? optionLabel(String(option.label)) : String(value);
    }

    return String(value);
}

// One dialog, for adding (editing = null) or editing an entry.
const dialogOpen = ref(false);
const editing = ref<Entry | null>(null);

function openAdd(): void {
    editing.value = null;
    dialogOpen.value = true;
}

function openEdit(entry: Entry): void {
    editing.value = entry;
    dialogOpen.value = true;
}

const formAction = computed(() =>
    editing.value
        ? LookupController.update.form({
              list: props.list,
              entry: editing.value.id,
          })
        : LookupController.store.form(props.list),
);

function fieldValue(name: string): string {
    const value = editing.value?.[name];

    if (typeof value === 'boolean') {
        return value ? '1' : '0';
    }

    return value === null || value === undefined ? '' : String(value);
}

function saved(): void {
    show(editing.value ? t('lists.saved') : t('lists.added'));
    dialogOpen.value = false;
}

const listName = computed(() => t(`lists.names.${props.list}`));
const inputClass =
    'h-9 w-full rounded-[9px] border border-line-2 bg-surface px-[11px] text-sm';
</script>

<template>
    <Head :title="t('lists.title')" />

    <div class="flex flex-col gap-4">
        <p class="text-ink-2">{{ t('lists.description') }}</p>

        <nav
            :aria-label="t('lists.title')"
            class="flex flex-wrap gap-1.5"
            data-test="list-picker"
        >
            <Link
                v-for="item in lists"
                :key="item.key"
                :href="LookupController.index.url(item.key)"
                :aria-current="item.key === list ? 'page' : undefined"
                class="inline-flex items-center gap-1.5 rounded-full border border-line bg-surface px-[11px] py-[5px] text-[12.5px] font-[550] text-ink-2 no-underline hover:bg-surface-2 aria-[current=page]:border-navy aria-[current=page]:bg-navy aria-[current=page]:text-navy-ink"
            >
                {{ t(`lists.names.${item.key}`) }}
                <span class="text-[11px] tabular-nums opacity-75">{{
                    item.count
                }}</span>
            </Link>
        </nav>

        <div class="flex flex-wrap items-center gap-2">
            <label class="relative max-w-xs flex-1">
                <span class="sr-only">{{ t('lists.search') }}</span>
                <Search
                    class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-ink-3"
                />
                <Input
                    v-model="query"
                    type="search"
                    :placeholder="t('lists.search')"
                    :aria-label="t('lists.search')"
                    class="pl-9"
                />
            </label>
            <Button data-test="add-entry" @click="openAdd">
                <Plus class="size-4" />{{ t('lists.add') }}
            </Button>
        </div>

        <div class="overflow-x-auto rounded-xl border border-line">
            <table class="w-full border-collapse text-sm">
                <thead>
                    <tr>
                        <th
                            v-for="field in fields"
                            :key="field.name"
                            class="border-b border-line px-3 py-2.5 text-left text-[11.5px] font-semibold tracking-[0.06em] whitespace-nowrap text-ink-3 uppercase"
                        >
                            {{ t(`lists.fields.${field.name}`) }}
                        </th>
                        <th
                            class="border-b border-line px-3 py-2.5 text-left text-[11.5px] font-semibold tracking-[0.06em] text-ink-3 uppercase"
                        >
                            {{ t('lists.status') }}
                        </th>
                        <th class="border-b border-line px-3 py-2.5">
                            <span class="sr-only">{{ t('lists.edit') }}</span>
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="entry in visible"
                        :key="entry.id"
                        :class="{ 'text-ink-3': !entry.is_active }"
                        :data-test="`entry-${entry.id}`"
                    >
                        <td
                            v-for="field in fields"
                            :key="field.name"
                            class="border-b border-line px-3 py-2.5"
                        >
                            {{ display(field, entry[field.name]) }}
                        </td>
                        <td class="border-b border-line px-3 py-2.5">
                            <Pill :tone="entry.is_active ? 'ok' : 'neutral'">{{
                                entry.is_active
                                    ? t('lists.active')
                                    : t('lists.off')
                            }}</Pill>
                        </td>
                        <td class="border-b border-line px-3 py-2.5 text-right">
                            <Button
                                size="sm"
                                variant="outline"
                                @click="openEdit(entry)"
                            >
                                {{ t('lists.edit') }}
                            </Button>
                        </td>
                    </tr>
                    <tr v-if="visible.length === 0">
                        <td
                            :colspan="fields.length + 2"
                            class="px-4 py-[22px] text-center text-ink-3"
                        >
                            {{
                                entries.length === 0
                                    ? t('lists.empty')
                                    : t('lists.noMatch')
                            }}
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>

    <Dialog v-model:open="dialogOpen">
        <DialogContent>
            <Form
                :key="editing?.id ?? 'new'"
                v-bind="formAction"
                :options="{ preserveScroll: true }"
                class="space-y-5"
                v-slot="{ errors, processing }"
                @success="saved"
            >
                <DialogHeader>
                    <DialogTitle>
                        {{
                            editing
                                ? t('lists.editTitle', {
                                      name: String(editing.name),
                                  })
                                : t('lists.addTitle', { list: listName })
                        }}
                    </DialogTitle>
                    <DialogDescription>{{ listName }}</DialogDescription>
                </DialogHeader>

                <div
                    v-for="field in fields"
                    :key="field.name"
                    class="grid gap-1.5"
                >
                    <Label :for="`field-${field.name}`">
                        {{ t(`lists.fields.${field.name}`) }}
                        <span v-if="field.required" aria-hidden="true">*</span>
                    </Label>

                    <select
                        v-if="field.type === 'select'"
                        :id="`field-${field.name}`"
                        :name="field.name"
                        :required="field.required"
                        :class="inputClass"
                    >
                        <option
                            value=""
                            :selected="fieldValue(field.name) === ''"
                        >
                            {{ t('lists.choose') }}
                        </option>
                        <option
                            v-for="option in options[field.name]"
                            :key="option.value"
                            :value="option.value"
                            :selected="
                                String(option.value) === fieldValue(field.name)
                            "
                        >
                            {{ optionLabel(String(option.label))
                            }}{{
                                option.active ? '' : ` (${t('lists.offTag')})`
                            }}
                        </option>
                    </select>

                    <select
                        v-else-if="field.type === 'boolean'"
                        :id="`field-${field.name}`"
                        :name="field.name"
                        :class="inputClass"
                    >
                        <option
                            value="0"
                            :selected="fieldValue(field.name) !== '1'"
                        >
                            {{ t('lists.no') }}
                        </option>
                        <option
                            value="1"
                            :selected="fieldValue(field.name) === '1'"
                        >
                            {{ t('lists.yes') }}
                        </option>
                    </select>

                    <Input
                        v-else
                        :id="`field-${field.name}`"
                        :name="field.name"
                        :type="field.type === 'email' ? 'email' : 'text'"
                        :required="field.required"
                        :default-value="fieldValue(field.name)"
                    />

                    <InputError :message="errors[field.name]" />
                </div>

                <div v-if="editing" class="grid gap-1.5">
                    <Label for="field-is_active">{{ t('lists.status') }}</Label>
                    <select
                        id="field-is_active"
                        name="is_active"
                        :class="inputClass"
                    >
                        <option value="1" :selected="editing.is_active">
                            {{ t('lists.active') }}
                        </option>
                        <option value="0" :selected="!editing.is_active">
                            {{ t('lists.off') }}
                        </option>
                    </select>
                </div>

                <DialogFooter class="gap-2">
                    <Button
                        type="button"
                        variant="secondary"
                        @click="dialogOpen = false"
                    >
                        {{ t('lists.cancel') }}
                    </Button>
                    <Button
                        type="submit"
                        :disabled="processing"
                        data-test="save-entry"
                    >
                        {{ editing ? t('lists.save') : t('lists.add') }}
                    </Button>
                </DialogFooter>
            </Form>
        </DialogContent>
    </Dialog>
</template>
