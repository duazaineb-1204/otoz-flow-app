<script setup lang="ts">
import { Clock } from 'lucide-vue-next';
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import type { CertificateExpirySummary } from '@/lib/certificateExpiry';
import { expiryHeadline, reminderNote } from '@/lib/certificateExpiry';

/**
 * Certificate expiry banner (design: Export Cert stage panels): plain
 * while far off, amber within the first reminder, red once expired.
 */
const props = defineProps<{
    expiry: CertificateExpirySummary;
    certificate: string;
}>();

const { t } = useI18n();

const tone = computed(
    () =>
        ({
            normal: 'bg-surface-2 text-ink',
            warning: 'bg-warn-bg',
            expired: 'bg-bad-bg',
        })[props.expiry.status],
);
const icon = computed(
    () =>
        ({ normal: 'text-ink-2', warning: 'text-warn', expired: 'text-bad' })[
            props.expiry.status
        ],
);
</script>

<template>
    <div
        :role="expiry.status === 'normal' ? undefined : 'alert'"
        class="flex items-start gap-2.5 rounded-xl px-3.5 py-2.5 text-[12.5px]"
        :class="tone"
        :data-test="`expiry-${expiry.status}`"
    >
        <Clock class="mt-0.5 size-4 shrink-0" :class="icon" />
        <div>
            <b>{{ expiryHeadline(expiry, certificate, t) }}</b>
            {{ reminderNote(expiry.reminders, t) }}
        </div>
    </div>
</template>
