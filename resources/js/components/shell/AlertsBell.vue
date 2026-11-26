<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import { Bell } from 'lucide-vue-next';
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import AlertController from '@/actions/App/Http/Controllers/AlertController';
import Pill from '@/components/flow/Pill.vue';
import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from '@/components/ui/popover';
import { useCarDrawer } from '@/composables/useCarDrawer';
import type { AlertRow } from '@/lib/alerts';
import { alertText, levelTone } from '@/lib/alerts';
import { alerts as alertsPage } from '@/routes';

/**
 * The top bar's bell (design `bellPop()`): the latest alerts in a pop-up,
 * mark one or all as read, and a link to the Alerts page.
 */
defineProps<{ buttonClass: string }>();

const { t, locale } = useI18n();
const page = usePage();
const { openCar } = useCarDrawer();

const open = ref(false);
const loading = ref(false);
const failed = ref(false);
const rows = ref<AlertRow[]>([]);

const unread = computed(
    () => (page.props.auth.unreadAlerts as number | undefined) ?? 0,
);

async function load(): Promise<void> {
    loading.value = true;
    failed.value = false;

    try {
        const response = await fetch(AlertController.latest.url(), {
            headers: { Accept: 'application/json' },
        });

        if (!response.ok) {
            throw new Error(String(response.status));
        }

        rows.value = ((await response.json()) as { alerts: AlertRow[] }).alerts;
    } catch {
        failed.value = true;
    } finally {
        loading.value = false;
    }
}

function toggle(value: boolean): void {
    open.value = value;

    if (value) {
        void load();
    }
}

const visit = { preserveScroll: true, preserveState: true, only: ['auth'] };

function markRead(alert: AlertRow): void {
    if (alert.read) {
        return;
    }

    alert.read = true;
    router.post(AlertController.read.url({ alert: alert.id }), {}, visit);
}

function markAll(): void {
    rows.value.forEach((alert) => (alert.read = true));
    router.post(AlertController.readAll.url(), {}, visit);
}

function choose(alert: AlertRow): void {
    markRead(alert);

    if (alert.carId) {
        open.value = false;
        openCar(alert.carId);
    }
}

function when(iso: string): string {
    return new Date(iso).toLocaleString(
        locale.value === 'ja' ? 'ja-JP' : 'en-GB',
        { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' },
    );
}
</script>

<template>
    <Popover :open="open" @update:open="toggle">
        <PopoverTrigger as-child>
            <button
                type="button"
                :class="[buttonClass, 'relative']"
                :aria-label="
                    unread > 0
                        ? t('bell.labelUnread', { count: unread })
                        : t('shell.notifications')
                "
                data-test="bell"
            >
                <Bell class="size-5" />
                <span
                    v-if="unread > 0"
                    class="absolute top-1 right-1 grid min-w-4 place-items-center rounded-full bg-bad px-1 text-[10px] leading-4 font-bold text-white tabular-nums"
                    aria-hidden="true"
                    >{{ unread > 99 ? '99+' : unread }}</span
                >
            </button>
        </PopoverTrigger>
        <PopoverContent
            align="end"
            class="w-[360px] max-w-[calc(100vw-24px)] p-0"
            data-test="bell-pop"
        >
            <div
                class="flex items-center justify-between border-b border-line px-3.5 py-2.5"
            >
                <h2 class="text-[14px] font-[650]">
                    {{ t('shell.notifications') }}
                </h2>
                <button
                    v-if="rows.some((a) => !a.read)"
                    type="button"
                    class="text-[12px] font-semibold text-navy hover:underline"
                    data-test="bell-read-all"
                    @click="markAll"
                >
                    {{ t('bell.markAll') }}
                </button>
            </div>

            <p
                v-if="loading && !rows.length"
                class="px-3.5 py-6 text-center text-[12.5px] text-ink-3"
            >
                {{ t('bell.loading') }}
            </p>
            <p
                v-else-if="failed"
                class="px-3.5 py-6 text-center text-[12.5px] text-bad"
            >
                {{ t('bell.failed') }}
            </p>
            <p
                v-else-if="!rows.length"
                class="px-3.5 py-6 text-center text-[12.5px] text-ink-2"
            >
                {{ t('bell.empty') }}
            </p>
            <ul v-else class="max-h-[60vh] overflow-auto">
                <li
                    v-for="alert in rows"
                    :key="alert.id"
                    class="flex items-start gap-2 border-t border-line px-3.5 py-2.5 first:border-t-0"
                    :class="alert.read ? '' : 'bg-navy-soft/40'"
                >
                    <button
                        type="button"
                        class="min-w-0 flex-1 text-left"
                        @click="choose(alert)"
                    >
                        <span
                            class="flex items-center gap-1.5 text-[12.5px] font-semibold"
                        >
                            <span
                                class="size-2 shrink-0 rounded-full"
                                :class="
                                    alert.read ? 'bg-transparent' : 'bg-navy'
                                "
                                aria-hidden="true"
                            />
                            {{ t(`alerts.names.${alert.type}`) }}
                            <span
                                v-if="alert.folderNo"
                                class="font-mono font-normal text-ink-2"
                                >· {{ alert.folderNo }}</span
                            >
                        </span>
                        <span class="mt-0.5 block text-[12px] text-ink-2">{{
                            alertText(alert, t)
                        }}</span>
                        <span
                            class="mt-1 flex items-center gap-1.5 text-[11px] text-ink-3"
                        >
                            <Pill :tone="levelTone(alert.level)">{{
                                t(`alerts.levels.${alert.level}`)
                            }}</Pill>
                            {{ when(alert.at) }}
                        </span>
                    </button>
                    <button
                        v-if="!alert.read"
                        type="button"
                        class="shrink-0 rounded-md px-1.5 py-1 text-[11px] font-semibold text-navy hover:bg-surface-2"
                        :aria-label="t('bell.markOne')"
                        data-test="bell-read"
                        @click="markRead(alert)"
                    >
                        {{ t('bell.read') }}
                    </button>
                </li>
            </ul>

            <div class="border-t border-line px-3.5 py-2 text-center">
                <Link
                    :href="alertsPage()"
                    class="text-[12.5px] font-semibold text-navy hover:underline"
                    @click="open = false"
                    >{{ t('bell.seeAll') }}</Link
                >
            </div>
        </PopoverContent>
    </Popover>
</template>
