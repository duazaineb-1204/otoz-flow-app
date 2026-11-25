<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import SegmentedControl from '@/components/flow/SegmentedControl.vue';
import Heading from '@/components/Heading.vue';
import { usePreferences } from '@/composables/usePreferences';
import { useToast } from '@/composables/useToast';
import type { Locale } from '@/i18n';
import type { Appearance, UiMode } from '@/types';

defineOptions({ inheritAttrs: false });

/**
 * Settings > Language & look (design Account > "Language & look").
 */
const { t } = useI18n();
const { locale, theme, uiMode, setLocale, setTheme, setUiMode } =
    usePreferences();
const { show } = useToast();

const saved = () => show(t('preferences.saved'));

const language = computed<Locale>({
    get: () => locale.value,
    set: (value) => {
        setLocale(value);
        saved();
    },
});

const themeModel = computed<Appearance>({
    get: () => theme.value,
    set: (value) => {
        setTheme(value);
        saved();
    },
});

const modeModel = computed<UiMode>({
    get: () => uiMode.value,
    set: (value) => {
        setUiMode(value);
        saved();
    },
});
</script>

<template>
    <Head :title="t('preferences.title')" />

    <div class="flex flex-col space-y-6">
        <Heading
            variant="small"
            :title="t('preferences.title')"
            :description="t('preferences.description')"
        />

        <div class="grid gap-2">
            <span class="text-[12.5px] font-semibold text-ink-2">{{
                t('preferences.language')
            }}</span>
            <SegmentedControl
                v-model="language"
                size="md"
                :label="t('preferences.language')"
                :options="[
                    { value: 'en', label: 'English' },
                    { value: 'ja', label: '日本語' },
                ]"
                class="justify-self-start"
            />
        </div>

        <div class="grid gap-2">
            <span class="text-[12.5px] font-semibold text-ink-2">{{
                t('preferences.theme')
            }}</span>
            <SegmentedControl
                v-model="themeModel"
                size="md"
                :label="t('preferences.theme')"
                :options="[
                    { value: 'light', label: t('preferences.light') },
                    { value: 'dark', label: t('preferences.dark') },
                    { value: 'system', label: t('preferences.system') },
                ]"
                class="justify-self-start"
                data-test="theme-setting"
            />
        </div>

        <div class="grid gap-2">
            <span class="text-[12.5px] font-semibold text-ink-2">{{
                t('preferences.mode')
            }}</span>
            <SegmentedControl
                v-model="modeModel"
                size="md"
                :label="t('preferences.mode')"
                :options="[
                    { value: 'basic', label: t('preferences.basic') },
                    { value: 'advanced', label: t('preferences.advanced') },
                ]"
                class="justify-self-start"
                data-test="mode-setting"
            />
            <p class="text-[12.5px] text-ink-2">
                {{
                    uiMode === 'basic'
                        ? t('preferences.basicHelp')
                        : t('preferences.advancedHelp')
                }}
            </p>
        </div>
    </div>
</template>
