<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import Chip from '@/components/flow/Chip.vue';
import PageHeader from '@/components/flow/PageHeader.vue';
import Pill from '@/components/flow/Pill.vue';
import { Button } from '@/components/ui/button';
import { useAlertState } from '@/composables/useAlertState';
import { useCarDrawer } from '@/composables/useCarDrawer';
import type { AlertFilter, AlertRow } from '@/lib/alerts';
import {
    ALERT_FILTERS,
    alertText,
    filterAlerts,
    filterCounts,
    levelTone,
    openAlert,
} from '@/lib/alerts';
import { settings as alertSettings } from '@/routes/alerts';

defineOptions({ inheritAttrs: false });

/**
 * Alerts (design `alertsPage()`): everyone gets every alert; filter to
 * what matters. Opening one marks it read and opens its car.
 */
const props = defineProps<{ alerts: AlertRow[] }>();

const { t, locale } = useI18n();
const { openCar } = useCarDrawer();
const { unread, markRead, markAllRead } = useAlertState();
const filter = ref<AlertFilter>('all');
const list = computed(() => filterAlerts(props.alerts, filter.value));
// Tab counts; "Unread" is the shared count, same as the bell and rail.
const counts = computed(() => filterCounts(props.alerts, unread.value));

function when(iso: string): string {
    return new Date(iso).toLocaleString(
        locale.value === 'ja' ? 'ja-JP' : 'en-GB',
        {
            day: 'numeric',
            month: 'short',
            hour: '2-digit',
            minute: '2-digit',
        },
    );
}

// Reload this page's list along with the shared alert state.
const also = ['alerts'];

// Mark read first, then open the car once the server has it (opening the
// car straight away cancelled the read request).
function open(alert: AlertRow): void {
    openAlert(
        alert,
        (id, then) => {
            alert.read = true;
            markRead(id, { also, then });
        },
        openCar,
    );
}

function readAll(): void {
    props.alerts.forEach((alert) => (alert.read = true));
    markAllRead({ also });
}
</script>

<template>
    <Head :title="t('nav.alerts')" />

    <div class="flex max-w-[980px] flex-col gap-4 px-6 py-5 max-[620px]:px-4">
        <PageHeader
            :title="t('nav.alerts')"
            :description="t('alerts.subtitle')"
        >
            <template #actions>
                <Button
                    variant="secondary"
                    data-test="read-all"
                    @click="readAll"
                    >{{ t('alerts.readAll') }}</Button
                >
                <Button variant="secondary" as-child>
                    <Link :href="alertSettings()">{{
                        t('alerts.settings')
                    }}</Link>
                </Button>
            </template>
        </PageHeader>

        <div class="flex flex-wrap gap-1.5">
            <Chip
                v-for="key in ALERT_FILTERS"
                :key="key"
                :pressed="filter === key"
                :count="counts[key]"
                @click="filter = key"
                >{{ t(`alerts.filters.${key}`) }}</Chip
            >
        </div>

        <section class="rounded-2xl bg-surface shadow-card">
            <p
                v-if="list.length === 0"
                class="px-4 py-8 text-center text-[13px] text-ink-2"
            >
                {{ t('alerts.empty') }}
            </p>
            <ul>
                <li
                    v-for="alert in list"
                    :key="alert.id"
                    class="flex items-center gap-3 border-t border-line px-4 py-3 first:border-t-0"
                    :class="alert.read ? 'opacity-70' : ''"
                    :data-test="`alert-${alert.id}`"
                >
                    <span
                        class="size-2 shrink-0 rounded-full"
                        :class="alert.read ? 'bg-line-2' : 'bg-navy'"
                        :aria-label="
                            alert.read ? undefined : t('alerts.unread')
                        "
                    />
                    <Pill :tone="levelTone(alert.level)">{{
                        t(`alerts.levels.${alert.level}`)
                    }}</Pill>
                    <div class="min-w-0 flex-1">
                        <div class="text-[12.5px] font-semibold">
                            {{ t(`alerts.names.${alert.type}`) }}
                            <span v-if="alert.folderNo" class="font-mono"
                                >· {{ alert.folderNo }}</span
                            >
                        </div>
                        <div class="text-[12.5px] text-ink-2">
                            {{ alertText(alert, t) }}
                        </div>
                    </div>
                    <span class="text-[11.5px] whitespace-nowrap text-ink-3">{{
                        when(alert.at)
                    }}</span>
                    <Button
                        size="sm"
                        variant="secondary"
                        @click="open(alert)"
                        >{{
                            alert.kind === 'mention'
                                ? t('alerts.reply')
                                : t('alerts.open')
                        }}</Button
                    >
                </li>
            </ul>
        </section>
    </div>
</template>
