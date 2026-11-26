<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { Check, ScanLine, Upload } from 'lucide-vue-next';
import { computed, reactive, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import DocumentController from '@/actions/App/Http/Controllers/DocumentController';
import ScanController from '@/actions/App/Http/Controllers/ScanController';
import SearchController from '@/actions/App/Http/Controllers/SearchController';
import StageFieldController from '@/actions/App/Http/Controllers/StageFieldController';
import PageHeader from '@/components/flow/PageHeader.vue';
import Pill from '@/components/flow/Pill.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useAddCar } from '@/composables/useAddCar';
import { useCarDrawer } from '@/composables/useCarDrawer';
import { fieldLabelKey } from '@/lib/stageWork';

defineOptions({ inheritAttrs: false });

/**
 * Scan & Fill (PLAN.md 2.2): Upload → Reading → Review → Applied. Review
 * shows each value next to what is saved: keep it or use the document's.
 * Low-confidence values need "I checked it". Applying uploads the file and
 * saves each value through the usual endpoints (all rules apply).
 */
type Saved = Record<
    string,
    { value: unknown; lock: string | null; type: string }
>;

const props = defineProps<{
    driver: string;
    fields: Record<string, Record<string, string[]>>;
    car: { id: number; folderNo: string; lifecycle: string } | null;
    saved: Saved;
}>();

const { t } = useI18n();
const { openAddCar } = useAddCar();
const { openCar } = useCarDrawer();

const step = ref<'upload' | 'reading' | 'review' | 'applied'>('upload');
const type = ref('');
const file = ref<File | null>(null);
const search = ref('');
const hits = ref<{ id: number; folderNo: string; title: string }[]>([]);
const rows = reactive<
    Record<
        string,
        {
            use: 'keep' | 'document';
            value: string;
            confidence: number | null;
            checked: boolean;
        }
    >
>({});
const results = ref<Record<string, string>>({});
const busy = ref(false);
// Why reading failed (scan.errors.*), or null. Manual entry still works.
const readError = ref<string | null>(null);

const keys = computed(() =>
    type.value ? Object.values(props.fields[type.value] ?? {}).flat() : [],
);
const stageOf = (key: string) =>
    Object.entries(props.fields[type.value] ?? {}).find(([, list]) =>
        list.includes(key),
    )?.[0] ?? '';

async function find(): Promise<void> {
    if (search.value.trim().length < 2) {
        hits.value = [];

        return;
    }

    const response = await fetch(
        SearchController.url({ query: { q: search.value } }),
        { headers: { Accept: 'application/json' } },
    );
    hits.value = (await response.json()).cars;
}

function pickCar(id: number): void {
    router.get(
        ScanController.index.url({ query: { car: id } }),
        {},
        { preserveState: false },
    );
}

const xsrf = () =>
    decodeURIComponent(
        document.cookie
            .split('; ')
            .find((c) => c.startsWith('XSRF-TOKEN='))
            ?.split('=')[1] ?? '',
    );
const headers = () => ({
    Accept: 'application/json',
    'X-XSRF-TOKEN': xsrf(),
    'X-Requested-With': 'XMLHttpRequest',
});

async function read(): Promise<void> {
    if (!file.value || !type.value) {
        return;
    }

    step.value = 'reading';
    readError.value = null;
    const body = new FormData();
    body.append('car_id', String(props.car?.id ?? ''));
    body.append('type', type.value);
    body.append('file', file.value);
    let found: Record<string, { value: string; confidence: number }> = {};

    try {
        const response = await fetch(ScanController.read.url(), {
            method: 'POST',
            headers: headers(),
            body,
        });
        const json = await response.json().catch(() => ({}));

        if (response.ok) {
            found = json.values ?? {};
        } else {
            readError.value =
                typeof json.error === 'string'
                    ? json.error
                    : json.errors?.file
                      ? 'file'
                      : 'unavailable';
        }
    } catch {
        readError.value = 'unavailable';
    }

    for (const key of keys.value) {
        rows[key] = {
            use: found[key] ? 'document' : 'keep',
            value: found[key]?.value ?? '',
            confidence: found[key]?.confidence ?? null,
            checked: (found[key]?.confidence ?? 1) >= 0.8,
        };
    }

    step.value = 'review';
}

async function apply(): Promise<void> {
    if (!props.car || !file.value) {
        return;
    }

    busy.value = true;
    results.value = {};

    // 1. The document (replacing confirmed by applying).
    const upload = new FormData();
    upload.append('type', type.value);
    upload.append('files[]', file.value);
    upload.append('replace', '1');
    const up = await fetch(
        DocumentController.store.url({ car: props.car.id }),
        { method: 'POST', headers: headers(), body: upload },
    );
    results.value.document = up.ok
        ? 'ok'
        : Object.values((await up.json()).errors ?? {})
              .flat()
              .join(' ') || t('scan.failed');

    // 2. Each value the person chose to use.
    for (const key of keys.value) {
        const row = rows[key];

        if (row.use !== 'document' || row.value === '' || !row.checked) {
            continue;
        }

        const response = await fetch(
            StageFieldController.update.url({
                car: props.car.id,
                stage: stageOf(key),
            }),
            {
                method: 'PATCH',
                headers: { ...headers(), 'Content-Type': 'application/json' },
                body: JSON.stringify({ field: key, value: row.value }),
            },
        );
        results.value[key] = response.ok
            ? 'ok'
            : Object.values((await response.json()).errors ?? {})
                  .flat()
                  .join(' ') || t('scan.failed');
    }

    busy.value = false;
    step.value = 'applied';
    router.reload({ only: ['saved'] });
}

const savedText = (key: string) => {
    const value = props.saved[key]?.value;

    return value === null || value === undefined || value === ''
        ? '—'
        : String(value);
};
</script>

<template>
    <Head :title="t('nav.scan')" />

    <div class="flex max-w-[980px] flex-col gap-4 px-6 py-5 max-[620px]:px-4">
        <PageHeader :title="t('nav.scan')" :description="t('scan.subtitle')">
            <template #actions>
                <Pill tone="info">{{ t(`scan.drivers.${driver}`) }}</Pill>
            </template>
        </PageHeader>

        <ol class="flex flex-wrap gap-2 text-[12px]" aria-label="steps">
            <li
                v-for="s in ['upload', 'reading', 'review', 'applied']"
                :key="s"
            >
                <Pill :tone="step === s ? 'navy' : 'neutral'">{{
                    t(`scan.steps.${s}`)
                }}</Pill>
            </li>
        </ol>

        <!-- Car -->
        <section class="rounded-2xl bg-surface px-4 py-3.5 shadow-card">
            <h2 class="mb-2 text-[15px] font-[650]">{{ t('scan.car') }}</h2>
            <div
                v-if="car"
                class="flex flex-wrap items-center gap-2 text-[13px]"
            >
                <button
                    type="button"
                    class="font-mono font-semibold text-navy hover:underline"
                    @click="openCar(car.id)"
                >
                    {{ car.folderNo }}
                </button>
                <Pill v-if="car.lifecycle !== 'active'" tone="bad">{{
                    t(`drawer.lifecycle.${car.lifecycle}`)
                }}</Pill>
                <Button
                    size="sm"
                    variant="ghost"
                    @click="router.get(ScanController.index.url())"
                    >{{ t('scan.change') }}</Button
                >
            </div>
            <div v-else class="flex flex-col gap-2">
                <div class="flex flex-wrap gap-2">
                    <Input
                        v-model="search"
                        class="w-72 max-w-full"
                        :placeholder="t('scan.findCar')"
                        :aria-label="t('scan.findCar')"
                        @input="find"
                    />
                    <Button variant="secondary" @click="openAddCar">{{
                        t('scan.createCar')
                    }}</Button>
                </div>
                <button
                    v-for="hit in hits"
                    :key="hit.id"
                    type="button"
                    class="text-left text-[13px] hover:underline"
                    @click="pickCar(hit.id)"
                >
                    <span class="font-mono font-semibold text-navy">{{
                        hit.folderNo
                    }}</span>
                    · {{ hit.title }}
                </button>
            </div>
        </section>

        <!-- Upload -->
        <section
            v-if="car && step === 'upload'"
            class="flex flex-col gap-3 rounded-2xl bg-surface px-4 py-3.5 shadow-card"
        >
            <div class="flex flex-col gap-[5px]">
                <label
                    for="scan-type"
                    class="text-[12.5px] font-semibold text-ink-2"
                    >{{ t('documents.type') }}</label
                >
                <select
                    id="scan-type"
                    v-model="type"
                    class="h-9 w-72 max-w-full rounded-[9px] border border-line-2 bg-surface px-[11px] text-sm"
                >
                    <option value="">{{ t('documents.chooseType') }}</option>
                    <option
                        v-for="key in Object.keys(fields)"
                        :key="key"
                        :value="key"
                    >
                        {{ t(`docs.${key}`) }}
                    </option>
                </select>
            </div>
            <label
                for="scan-file"
                class="flex cursor-pointer flex-col items-center gap-1 rounded-xl border border-dashed border-line-2 px-4 py-6 text-center hover:border-navy"
            >
                <Upload class="size-6 text-ink-3" />
                <b class="text-[13px]">{{
                    file ? file.name : t('documents.chooseOne')
                }}</b>
                <span class="text-[11.5px] text-ink-3">{{
                    t('documents.limits', { mb: 30 })
                }}</span>
                <input
                    id="scan-file"
                    type="file"
                    class="sr-only"
                    accept=".jpg,.jpeg,.png,.gif,.webp,.pdf"
                    @change="
                        file =
                            ($event.target as HTMLInputElement).files?.[0] ??
                            null
                    "
                />
            </label>
            <div>
                <Button
                    :disabled="!type || !file"
                    data-test="scan-read"
                    @click="read"
                    ><ScanLine class="size-4" />{{ t('scan.read') }}</Button
                >
            </div>
        </section>

        <p
            v-if="step === 'reading'"
            class="rounded-2xl bg-surface px-4 py-6 text-center shadow-card"
        >
            {{ t('scan.reading') }}
        </p>

        <!-- Review -->
        <section
            v-if="car && step === 'review'"
            class="flex flex-col gap-3 rounded-2xl bg-surface px-4 py-3.5 shadow-card"
            data-test="scan-review"
        >
            <p
                v-if="readError"
                role="alert"
                class="rounded-xl bg-warn-bg px-3.5 py-2.5 text-[12.5px]"
                data-test="scan-error"
            >
                {{ t(`scan.errors.${readError}`) }}
                {{ t('scan.typeInstead') }}
            </p>
            <p
                v-else-if="
                    Object.values(rows).some((r) => r.use === 'document')
                "
                class="rounded-xl bg-info-bg px-3.5 py-2.5 text-[12.5px]"
            >
                {{ t('scan.readNote') }}
            </p>
            <p v-else class="rounded-xl bg-info-bg px-3.5 py-2.5 text-[12.5px]">
                {{ t('scan.nothingFound') }} {{ t('scan.typeInstead') }}
            </p>
            <table class="w-full text-[13px]">
                <thead class="text-left text-[11.5px] text-ink-3">
                    <tr>
                        <th class="py-1 font-semibold">
                            {{ t('scan.field') }}
                        </th>
                        <th class="py-1 font-semibold">
                            {{ t('scan.saved') }}
                        </th>
                        <th class="py-1 font-semibold">
                            {{ t('scan.document') }}
                        </th>
                        <th class="py-1 font-semibold">{{ t('scan.use') }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="key in keys"
                        :key="key"
                        class="border-t border-line align-top"
                    >
                        <td class="py-2 pr-2 font-semibold">
                            {{ t(fieldLabelKey(key)) }}
                        </td>
                        <td class="py-2 pr-2 text-ink-2">
                            {{ savedText(key) }}
                        </td>
                        <td class="py-2 pr-2">
                            <Input
                                v-model="rows[key].value"
                                :aria-label="t(fieldLabelKey(key))"
                                :type="
                                    saved[key]?.type === 'date'
                                        ? 'date'
                                        : 'text'
                                "
                                :disabled="
                                    saved[key]?.lock !== null &&
                                    saved[key]?.lock !== undefined
                                "
                                @input="rows[key].use = 'document'"
                            />
                            <label
                                v-if="
                                    rows[key].confidence !== null &&
                                    rows[key].confidence! < 0.8
                                "
                                class="mt-1 flex items-center gap-1.5 text-[11.5px]"
                            >
                                <input
                                    v-model="rows[key].checked"
                                    type="checkbox"
                                    class="accent-navy"
                                />{{ t('scan.checked') }}
                            </label>
                            <p
                                v-if="saved[key]?.lock"
                                class="text-[11px] text-ink-3"
                            >
                                {{ t(`stageWork.locks.${saved[key].lock}`) }}
                            </p>
                        </td>
                        <td class="py-2">
                            <select
                                v-model="rows[key].use"
                                :aria-label="
                                    t('a11y.useValue', {
                                        field: t(fieldLabelKey(key)),
                                    })
                                "
                                class="h-9 rounded-[9px] border border-line-2 bg-surface px-2 text-sm"
                            >
                                <option value="keep">
                                    {{ t('scan.keep') }}
                                </option>
                                <option value="document">
                                    {{ t('scan.useDocument') }}
                                </option>
                            </select>
                        </td>
                    </tr>
                </tbody>
            </table>
            <div class="flex gap-2">
                <Button :disabled="busy" data-test="scan-apply" @click="apply"
                    ><Check class="size-4" />{{ t('scan.apply') }}</Button
                >
                <Button variant="secondary" @click="step = 'upload'">{{
                    t('carsPage.prev')
                }}</Button>
            </div>
        </section>

        <!-- Applied -->
        <section
            v-if="step === 'applied'"
            class="flex flex-col gap-2 rounded-2xl bg-surface px-4 py-3.5 shadow-card"
            data-test="scan-applied"
        >
            <h2 class="text-[15px] font-[650]">{{ t('scan.appliedTitle') }}</h2>
            <ul class="text-[13px]">
                <li v-for="(result, key) in results" :key="key">
                    <Pill :tone="result === 'ok' ? 'ok' : 'bad'">{{
                        result === 'ok' ? t('scan.saved') : t('scan.notSaved')
                    }}</Pill>
                    {{
                        key === 'document'
                            ? t(`docs.${type}`)
                            : t(fieldLabelKey(String(key)))
                    }}
                    <span v-if="result !== 'ok'" class="text-bad"
                        >· {{ result }}</span
                    >
                </li>
            </ul>
            <div class="flex gap-2">
                <Button
                    v-if="car"
                    variant="secondary"
                    @click="openCar(car.id)"
                    >{{ t('tasks.openCar') }}</Button
                >
                <Button
                    variant="secondary"
                    @click="
                        step = 'upload';
                        file = null;
                    "
                    >{{ t('scan.another') }}</Button
                >
            </div>
        </section>
    </div>
</template>
