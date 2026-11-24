<script setup lang="ts">
import { Bell, Menu, Moon, Plus, Search, Sun } from 'lucide-vue-next';
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import SegmentedControl from '@/components/flow/SegmentedControl.vue';
import { Button } from '@/components/ui/button';
import { usePreferences } from '@/composables/usePreferences';
import type { Locale } from '@/i18n';

/**
 * Top bar (design `.top`). Search, + New and the bell arrive with the
 * command palette, Add car and notifications; until then they are shown
 * but disabled, so the layout already matches the design.
 */
const props = defineProps<{
    menuExpanded: boolean;
    phone: boolean;
    collapsed: boolean;
}>();

const emit = defineEmits<{ toggleMenu: [] }>();

const { t } = useI18n();
const { locale, setLocale, resolvedTheme, setTheme } = usePreferences();

const language = computed<Locale>({
    get: () => locale.value,
    set: (value) => setLocale(value),
});

const shortcut =
    typeof navigator !== 'undefined' &&
    /Mac|iPhone|iPad/.test(navigator.platform)
        ? '⌘ K'
        : 'Ctrl K';

const menuTitle = computed(() => {
    if (props.phone) {
        return t('shell.menu');
    }

    return props.collapsed ? t('shell.expandMenu') : t('shell.collapseMenu');
});

const iconButton =
    'relative grid size-9 place-items-center rounded-[9px] text-ink-2 hover:bg-surface-2 hover:text-ink disabled:cursor-not-allowed disabled:opacity-45 disabled:hover:bg-transparent';
</script>

<template>
    <header
        class="relative z-[5] flex items-center gap-2.5 border-b border-line bg-surface px-5 py-2.5 max-[820px]:px-3 max-[820px]:py-2"
    >
        <button
            type="button"
            :class="iconButton"
            :aria-label="menuTitle"
            :title="menuTitle"
            :aria-expanded="menuExpanded"
            data-test="menu-toggle"
            @click="emit('toggleMenu')"
        >
            <Menu class="size-5" />
        </button>

        <button
            type="button"
            disabled
            :title="t('shell.comingSoon')"
            class="flex max-w-[520px] flex-1 cursor-not-allowed items-center gap-2 rounded-full border border-line bg-surface-2 px-3 py-[7px] text-left text-ink-3 max-[820px]:flex-none max-[820px]:px-[9px]"
        >
            <Search class="size-4 shrink-0" />
            <span class="truncate max-[820px]:sr-only">{{
                t('shell.search')
            }}</span>
            <kbd
                class="ml-auto rounded-[5px] border border-line-2 px-[5px] font-mono text-[11px] text-ink-3 max-[820px]:hidden"
                >{{ shortcut }}</kbd
            >
        </button>

        <span class="flex-1" />

        <Button disabled :title="t('shell.comingSoon')">
            <Plus class="size-4" />
            <span class="max-[820px]:sr-only">{{ t('shell.new') }}</span>
        </Button>

        <SegmentedControl
            v-model="language"
            :label="t('shell.language')"
            :options="[
                { value: 'en', label: 'EN' },
                { value: 'ja', label: '日本語' },
            ]"
            class="max-[820px]:hidden"
            data-test="language-toggle"
        />

        <button
            type="button"
            :class="[iconButton, 'max-[820px]:hidden']"
            :aria-label="
                resolvedTheme === 'dark'
                    ? t('shell.switchToLight')
                    : t('shell.switchToDark')
            "
            :title="
                resolvedTheme === 'dark'
                    ? t('shell.switchToLight')
                    : t('shell.switchToDark')
            "
            data-test="theme-toggle"
            @click="setTheme(resolvedTheme === 'dark' ? 'light' : 'dark')"
        >
            <Sun v-if="resolvedTheme === 'dark'" class="size-5" />
            <Moon v-else class="size-5" />
        </button>

        <button
            type="button"
            disabled
            :class="iconButton"
            :aria-label="t('shell.notifications')"
            :title="t('shell.comingSoon')"
        >
            <Bell class="size-5" />
        </button>
    </header>
</template>
