<script setup lang="ts">
import { AlertTriangle, FileText, Upload, X } from 'lucide-vue-next';
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import Pill from '@/components/flow/Pill.vue';
import { Button } from '@/components/ui/button';
import { useDocumentDialogs } from '@/composables/useDocumentDialogs';
import type { CertificateExpirySummary } from '@/lib/certificateExpiry';
import type { DocumentRow, DocumentsData } from '@/lib/documents';
import { documentRows, uploadedCount } from '@/lib/documents';

/**
 * Documents tab (design `docsTab()`): the important-documents banner, and
 * one row per type, Important first, with View / Replace (Copy BL: Add
 * version; yard photos: Add) / Delete, or Upload.
 */
const props = defineProps<{
    documents: DocumentsData;
    editable: boolean;
    ecExpiry: CertificateExpirySummary | null;
}>();

const { t } = useI18n();
const { openUpload, openView, openRemove } = useDocumentDialogs();

const rows = computed(() => documentRows(props.documents));
const count = computed(() => uploadedCount(props.documents));

const addLabel = (row: DocumentRow) =>
    props.documents.versioned.includes(row.type)
        ? t('documents.addVersion')
        : props.documents.multiple.includes(row.type)
          ? t('documents.add')
          : t('documents.replace');
</script>

<template>
    <div class="flex flex-col gap-3.5" data-test="documents-tab">
        <div
            v-if="documents.missingImportant.length"
            role="alert"
            class="flex items-start gap-2.5 rounded-xl bg-bad-bg px-3.5 py-2.5 text-[12.5px]"
            data-test="important-missing"
        >
            <AlertTriangle class="mt-0.5 size-4 shrink-0 text-bad" />
            <div>
                <b>{{ t('documents.importantMissing') }}</b>
                {{
                    documents.missingImportant
                        .map((type) => t(`docs.${type}`))
                        .join(t('dispatch.separator'))
                }}. {{ t('documents.remindersNote') }}
            </div>
        </div>

        <section class="rounded-2xl bg-surface shadow-card">
            <div class="flex items-center gap-2 px-4 pt-3.5 pb-1">
                <h2 class="text-[15px] font-[650]">
                    {{ t('documents.title') }}
                </h2>
                <Pill class="tabular-nums">{{
                    t('documents.uploaded', { count }, count)
                }}</Pill>
                <Button
                    v-if="editable"
                    size="sm"
                    variant="secondary"
                    class="ml-auto"
                    data-test="upload-any"
                    @click="openUpload()"
                >
                    <Upload class="size-[14px]" />{{ t('documents.upload') }}
                </Button>
            </div>

            <template
                v-for="group in ['important', 'other'] as const"
                :key="group"
            >
                <h3
                    class="px-4 pt-3 pb-1 text-[11.5px] font-semibold tracking-wide text-ink-3 uppercase"
                >
                    {{ t(`documents.group.${group}`) }}
                </h3>
                <ul>
                    <li
                        v-for="row in rows[group]"
                        :key="row.type"
                        class="flex flex-wrap items-center gap-2 border-t border-line px-4 py-2.5"
                        :data-test="`doc-row-${row.type}`"
                    >
                        <FileText class="size-4 shrink-0 text-ink-3" />
                        <div class="min-w-0 flex-1">
                            <div
                                class="flex flex-wrap items-center gap-1.5 text-[13px] font-semibold"
                            >
                                {{ t(`docs.${row.type}`) }}
                                <Pill
                                    v-if="
                                        documents.versioned.includes(
                                            row.type,
                                        ) && row.files.length > 1
                                    "
                                    >{{
                                        t('documents.versions', {
                                            count: row.files.length,
                                        })
                                    }}</Pill
                                >
                                <Pill
                                    v-if="
                                        row.type === 'export_certificate' &&
                                        row.files.length &&
                                        ecExpiry
                                    "
                                    :tone="
                                        ecExpiry.status === 'normal'
                                            ? 'neutral'
                                            : ecExpiry.status === 'warning'
                                              ? 'warn'
                                              : 'bad'
                                    "
                                    >{{
                                        t('documents.expiresIn', {
                                            days: ecExpiry.daysLeft,
                                        })
                                    }}</Pill
                                >
                            </div>
                            <div class="text-[11.5px] text-ink-3">
                                {{
                                    row.important
                                        ? t('documents.important')
                                        : t('documents.standard')
                                }}
                                <template v-if="row.files.length">
                                    ·
                                    {{
                                        row.files.length > 1
                                            ? t('documents.files', {
                                                  count: row.files.length,
                                              })
                                            : row.files[0].name
                                    }}
                                    <template v-if="row.files[0].uploadedBy">
                                        ·
                                        {{
                                            t('documents.by', {
                                                name: row.files[0].uploadedBy,
                                            })
                                        }}</template
                                    >
                                </template>
                            </div>
                        </div>
                        <template v-if="row.files.length">
                            <Button
                                size="sm"
                                variant="ghost"
                                :data-test="`view-${row.type}`"
                                @click="openView(row.files[0].id)"
                                >{{ t('documents.view') }}</Button
                            >
                            <Button
                                v-if="editable"
                                size="sm"
                                variant="ghost"
                                @click="openUpload(row.type)"
                                >{{ addLabel(row) }}</Button
                            >
                            <Button
                                v-if="
                                    editable &&
                                    !documents.versioned.includes(row.type) &&
                                    row.files.length === 1
                                "
                                size="sm"
                                variant="ghost"
                                :aria-label="
                                    t('documents.deleteType', {
                                        type: t(`docs.${row.type}`),
                                    })
                                "
                                :data-test="`delete-${row.type}`"
                                @click="openRemove(row.files[0].id)"
                            >
                                <X class="size-[14px]" />
                            </Button>
                        </template>
                        <Button
                            v-else-if="editable"
                            size="sm"
                            variant="secondary"
                            :data-test="`upload-${row.type}`"
                            @click="openUpload(row.type)"
                            >{{ t('documents.upload') }}</Button
                        >
                    </li>
                </ul>
            </template>
        </section>

        <p class="text-[11.5px] text-ink-3">{{ t('documents.footnote') }}</p>
    </div>
</template>
