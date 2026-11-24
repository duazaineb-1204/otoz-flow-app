<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { Bell, House, LayoutGrid, Menu, ScanLine } from 'lucide-vue-next';
import { useI18n } from 'vue-i18n';
import { useCurrentUrl } from '@/composables/useCurrentUrl';
import { board, dashboard } from '@/routes';

/**
 * Phone tab bar (design `.tabbar`, ≤820px): Today, Board, Scan, Alerts,
 * More. Scan and Alerts stay disabled until their pages exist.
 */
const emit = defineEmits<{ openMenu: [] }>();

const { t } = useI18n();
const { isCurrentUrl } = useCurrentUrl();

const tab =
    'flex flex-1 flex-col items-center gap-0.5 py-1 text-[10.5px] font-semibold text-ink-3 no-underline';
</script>

<template>
    <nav
        :aria-label="t('shell.quickNav')"
        class="fixed inset-x-0 bottom-0 z-[35] hidden border-t border-line bg-surface px-1.5 pt-1.5 pb-[calc(6px+env(safe-area-inset-bottom))] max-[820px]:flex"
        data-test="tab-bar"
    >
        <Link
            :href="dashboard()"
            :aria-current="isCurrentUrl(dashboard()) ? 'page' : undefined"
            :class="[tab, 'aria-[current=page]:text-navy']"
        >
            <House class="size-5" />{{ t('nav.today') }}
        </Link>
        <Link
            :href="board()"
            :aria-current="isCurrentUrl(board()) ? 'page' : undefined"
            :class="[tab, 'aria-[current=page]:text-navy']"
        >
            <LayoutGrid class="size-5" />{{ t('nav.board') }}
        </Link>
        <span
            v-for="item in [
                { key: 'scan', icon: ScanLine, label: t('shell.scan') },
                { key: 'alerts', icon: Bell, label: t('shell.alerts') },
            ]"
            :key="item.key"
            role="link"
            aria-disabled="true"
            :title="t('shell.comingSoon')"
            :class="[tab, 'opacity-45']"
        >
            <component :is="item.icon" class="size-5" />{{ item.label }}
        </span>
        <button type="button" :class="tab" @click="emit('openMenu')">
            <Menu class="size-5" />{{ t('shell.more') }}
        </button>
    </nav>
</template>
