<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import SegmentedControl from '@/components/flow/SegmentedControl.vue';
import BrandMark from '@/components/shell/BrandMark.vue';
import { usePreferences } from '@/composables/usePreferences';
import type { Locale } from '@/i18n';

/**
 * Sign-in pages (design `.auth`): navy side panel with the 11 stage colours,
 * the form on the right. One column on phones.
 */
const { title = '', description = '' } = defineProps<{
    title?: string;
    description?: string;
}>();

const { t } = useI18n();
const { locale, setLocale } = usePreferences();

const language = computed<Locale>({
    get: () => locale.value,
    set: (value) => setLocale(value),
});

// The stage bar: one colour per step, from the server's StageCatalog.
const page = usePage();
const stages = computed(() => page.props.stages);
</script>

<template>
    <div
        class="grid min-h-dvh grid-cols-[minmax(320px,0.9fr)_1.1fr] max-[820px]:grid-cols-1"
    >
        <aside
            class="flex flex-col justify-between gap-6 bg-[#0f2540] p-8 text-white max-[820px]:p-5 dark:bg-[#0b1119]"
        >
            <div class="flex items-center gap-2.5">
                <BrandMark />
                <b class="text-[17px] tracking-[-0.01em]">OTOZ Flow</b>
            </div>
            <div>
                <h1
                    class="mb-3 text-[34px] font-[650] text-white max-[820px]:text-[24px]"
                >
                    {{ t('auth.tagline') }}
                </h1>
                <p class="max-w-[40ch] text-[#c9d4e2]">{{ t('auth.intro') }}</p>
            </div>
            <div class="flex gap-1" aria-hidden="true" data-test="stage-bar">
                <i
                    v-for="stage in stages"
                    :key="stage.key"
                    :title="stage.label"
                    class="h-[5px] flex-1 rounded-[9px]"
                    :style="{ background: `var(--st${stage.position})` }"
                />
            </div>
        </aside>

        <main
            class="flex flex-col items-center justify-center gap-6 p-6 md:p-10"
        >
            <div class="flex w-full max-w-sm justify-end">
                <SegmentedControl
                    v-model="language"
                    :label="t('shell.language')"
                    :options="[
                        { value: 'en', label: 'EN' },
                        { value: 'ja', label: '日本語' },
                    ]"
                />
            </div>
            <div class="flex w-full max-w-sm flex-col gap-6">
                <div class="space-y-1.5">
                    <h1 class="text-[24px] font-[650] tracking-[-0.01em]">
                        {{ title }}
                    </h1>
                    <p class="text-ink-2">{{ description }}</p>
                </div>
                <slot />
            </div>
        </main>
    </div>
</template>
