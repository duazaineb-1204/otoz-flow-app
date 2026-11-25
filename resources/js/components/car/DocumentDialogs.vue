<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { AlertTriangle, Upload } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import DocumentController from '@/actions/App/Http/Controllers/DocumentController';
import Pill from '@/components/flow/Pill.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Spinner } from '@/components/ui/spinner';
import { useDocumentDialogs } from '@/composables/useDocumentDialogs';
import type { DocumentsData } from '@/lib/documents';
import { fileSize, uploadMode } from '@/lib/documents';

/**
 * Upload document, view (yard photos as a gallery with "Set as cover"),
 * and "Delete this document?" (design `updoc`, `viewdoc`, `deldoc`).
 */
const props = defineProps<{
    carId: number;
    folderNo: string;
    documents: DocumentsData;
    editable: boolean;
}>();

const { t } = useI18n();
const { upload, view, remove } = useDocumentDialogs();

// --- Upload -----------------------------------------------------------------
const type = ref('');
const files = ref<File[]>([]);
const processing = ref(false);
const errors = ref<Record<string, string>>({});

watch(upload, (value) => {
    if (value) {
        type.value = value.type;
        files.value = [];
        errors.value = {};
    }
});

const mode = computed(() =>
    type.value ? uploadMode(props.documents, type.value) : 'new',
);
const many = computed(() => props.documents.multiple.includes(type.value));
const accept = computed(() =>
    props.documents.accept.map((ext) => `.${ext}`).join(','),
);
const versionNext = computed(
    () =>
        Math.max(
            0,
            ...props.documents.files
                .filter((file) => file.type === type.value)
                .map((file) => file.version),
        ) + 1,
);

function pick(event: Event): void {
    files.value = Array.from((event.target as HTMLInputElement).files ?? []);
}

function send(): void {
    errors.value = {};
    processing.value = true;

    router.post(
        DocumentController.store.url({ car: props.carId }),
        {
            type: type.value,
            files: files.value,
            // Clicking Upload under the warning is the confirmation.
            replace: mode.value === 'replace',
        },
        {
            forceFormData: true,
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => (upload.value = null),
            onError: (e) => (errors.value = e),
            onFinish: () => (processing.value = false),
        },
    );
}

// --- View -------------------------------------------------------------------
const viewing = computed(() =>
    props.documents.files.find((file) => file.id === view.value),
);
const gallery = computed(() =>
    viewing.value?.type === 'yard_pictures'
        ? props.documents.files.filter((file) => file.type === 'yard_pictures')
        : viewing.value
          ? [viewing.value]
          : [],
);

function cover(id: number): void {
    router.post(
        DocumentController.cover.url({ car: props.carId, document: id }),
        {},
        { preserveScroll: true, preserveState: true },
    );
}

// --- Delete -----------------------------------------------------------------
const removing = computed(() =>
    props.documents.files.find((file) => file.id === remove.value),
);

function destroy(): void {
    if (!removing.value) {
        return;
    }

    processing.value = true;
    router.delete(
        DocumentController.destroy.url({
            car: props.carId,
            document: removing.value.id,
        }),
        {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => {
                remove.value = null;
                view.value = null;
            },
            onFinish: () => (processing.value = false),
        },
    );
}

const openModel = (target: typeof upload | typeof view | typeof remove) =>
    computed({
        get: () => target.value !== null,
        set: (value: boolean) => {
            if (!value) {
                target.value = null;
            }
        },
    });
const uploadOpen = openModel(upload);
const viewOpen = openModel(view);
const removeOpen = openModel(remove);
</script>

<template>
    <!-- Upload document -->
    <Dialog v-model:open="uploadOpen">
        <DialogContent data-test="upload-dialog">
            <DialogHeader>
                <DialogTitle>{{ t('documents.uploadTitle') }}</DialogTitle>
                <DialogDescription>{{
                    t('documents.uploadNote')
                }}</DialogDescription>
            </DialogHeader>

            <div class="flex flex-col gap-3">
                <div class="flex flex-col gap-[5px]">
                    <label
                        for="doc-type"
                        class="text-[12.5px] font-semibold text-ink-2"
                        >{{ t('documents.type') }}</label
                    >
                    <select
                        id="doc-type"
                        v-model="type"
                        class="h-9 w-full rounded-[9px] border border-line-2 bg-surface px-[11px] text-sm"
                    >
                        <option value="">
                            {{ t('documents.chooseType') }}
                        </option>
                        <option
                            v-for="key in documents.types"
                            :key="key"
                            :value="key"
                        >
                            {{ t(`docs.${key}`)
                            }}{{
                                documents.important.includes(key)
                                    ? ` · ${t('documents.important')}`
                                    : ''
                            }}
                        </option>
                    </select>
                </div>

                <label
                    for="doc-files"
                    class="flex cursor-pointer flex-col items-center gap-1 rounded-xl border border-dashed border-line-2 px-4 py-5 text-center hover:border-navy"
                >
                    <Upload class="size-6 text-ink-3" />
                    <b class="text-[13px]">{{
                        files.length
                            ? files.map((f) => f.name).join(', ')
                            : many
                              ? t('documents.chooseMany')
                              : t('documents.chooseOne')
                    }}</b>
                    <span class="text-[11.5px] text-ink-3">{{
                        t('documents.limits', { mb: documents.maxMb })
                    }}</span>
                    <input
                        id="doc-files"
                        type="file"
                        class="sr-only"
                        :accept="accept"
                        :multiple="many"
                        data-test="doc-files"
                        @change="pick"
                    />
                </label>

                <div
                    v-if="mode === 'replace'"
                    class="flex items-start gap-2 rounded-xl bg-warn-bg px-3.5 py-2.5 text-[12.5px]"
                    data-test="replace-warning"
                >
                    <AlertTriangle class="mt-0.5 size-4 shrink-0 text-warn" />
                    {{ t('documents.replaceWarning') }}
                </div>
                <p
                    v-else-if="mode === 'version' && versionNext > 1"
                    class="rounded-xl bg-info-bg px-3.5 py-2.5 text-[12.5px]"
                >
                    {{ t('documents.versionNote', { version: versionNext }) }}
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
                <Button variant="secondary" @click="upload = null">{{
                    t('inland.cancel')
                }}</Button>
                <Button
                    :disabled="processing || !type || files.length === 0"
                    data-test="upload-save"
                    @click="send"
                >
                    <Spinner v-if="processing" />
                    <Upload v-else class="size-4" />
                    {{
                        mode === 'replace'
                            ? t('documents.replace')
                            : t('documents.upload')
                    }}
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>

    <!-- View -->
    <Dialog v-model:open="viewOpen">
        <DialogContent class="sm:max-w-3xl" data-test="view-dialog">
            <DialogHeader v-if="viewing">
                <DialogTitle
                    >{{ t(`docs.${viewing.type}`) }} ·
                    {{ folderNo }}</DialogTitle
                >
                <DialogDescription>
                    {{ viewing.name }} · {{ fileSize(viewing.size) }}
                    <template v-if="viewing.uploadedBy">
                        · {{ t('documents.by', { name: viewing.uploadedBy }) }}
                    </template>
                </DialogDescription>
            </DialogHeader>

            <div
                v-if="gallery.length > 1 || viewing?.isImage"
                class="grid grid-cols-3 gap-2 max-[620px]:grid-cols-2"
            >
                <figure
                    v-for="file in gallery"
                    :key="file.id"
                    class="flex flex-col gap-1.5"
                >
                    <a :href="file.url" target="_blank" rel="noopener">
                        <img
                            v-if="file.isImage"
                            :src="file.url"
                            :alt="file.name"
                            class="aspect-[4/3] w-full rounded-lg border border-line object-cover"
                        />
                        <span
                            v-else
                            class="grid aspect-[4/3] place-items-center rounded-lg border border-line text-[12px]"
                            >{{ file.name }}</span
                        >
                    </a>
                    <div class="flex items-center gap-1">
                        <Pill v-if="file.isCover" tone="ok">{{
                            t('documents.cover')
                        }}</Pill>
                        <Button
                            v-else-if="
                                editable &&
                                file.type === 'yard_pictures' &&
                                file.isImage
                            "
                            size="sm"
                            variant="ghost"
                            :data-test="`set-cover-${file.id}`"
                            @click="cover(file.id)"
                            >{{ t('documents.setCover') }}</Button
                        >
                        <Button
                            v-if="editable && file.type === 'yard_pictures'"
                            size="sm"
                            variant="ghost"
                            class="ml-auto text-bad"
                            @click="remove = file.id"
                            >{{ t('documents.delete') }}</Button
                        >
                    </div>
                </figure>
            </div>
            <iframe
                v-else-if="viewing"
                :src="viewing.url"
                :title="viewing.name"
                class="h-[60vh] w-full rounded-lg border border-line bg-white"
            />

            <DialogFooter class="gap-2">
                <a
                    v-if="viewing"
                    :href="viewing.url"
                    target="_blank"
                    rel="noopener"
                    class="text-[12.5px] font-semibold text-navy underline-offset-2 hover:underline"
                    >{{ t('documents.openNewTab') }}</a
                >
                <Button variant="secondary" @click="view = null">{{
                    t('documents.close')
                }}</Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>

    <!-- Delete -->
    <Dialog v-model:open="removeOpen">
        <DialogContent data-test="delete-dialog">
            <DialogHeader>
                <DialogTitle>{{ t('documents.deleteTitle') }}</DialogTitle>
                <DialogDescription v-if="removing">{{
                    t('documents.deleteNote', {
                        type: t(`docs.${removing.type}`),
                        folder: folderNo,
                    })
                }}</DialogDescription>
            </DialogHeader>
            <DialogFooter class="gap-2">
                <Button variant="secondary" @click="remove = null">{{
                    t('documents.keep')
                }}</Button>
                <Button
                    variant="destructive"
                    :disabled="processing"
                    data-test="confirm-delete"
                    @click="destroy"
                    >{{ t('documents.delete') }}</Button
                >
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
