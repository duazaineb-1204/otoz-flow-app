<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { reactive } from 'vue';
import { useI18n } from 'vue-i18n';
import AlertController from '@/actions/App/Http/Controllers/AlertController';
import Heading from '@/components/Heading.vue';
import { useToast } from '@/composables/useToast';

defineOptions({ inheritAttrs: false });

/**
 * Settings > Alerts (design Account → Alerts): which alerts you get.
 * Email follows the same choices (critical alerts are emailed).
 */
type Prefs = { critical: boolean; mentions: boolean; success: boolean };

const props = defineProps<{ alertPreferences: Prefs }>();

const { t } = useI18n();
const { show } = useToast();
const prefs = reactive({ ...props.alertPreferences });

function save(): void {
    router.patch(
        AlertController.updateSettings.url(),
        { ...prefs },
        {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => show(t('preferences.saved')),
        },
    );
}
</script>

<template>
    <Head :title="t('settings.alerts')" />

    <div class="flex flex-col space-y-6">
        <Heading
            variant="small"
            :title="t('settings.alerts')"
            :description="t('alerts.settingsNote')"
        />

        <label
            v-for="key in ['critical', 'mentions', 'success'] as const"
            :key="key"
            class="flex cursor-pointer items-start gap-3 border-b border-line pb-3"
        >
            <input
                v-model="prefs[key]"
                type="checkbox"
                class="mt-0.5 size-[16px] accent-navy"
                :data-test="`pref-${key}`"
                @change="save"
            />
            <span>
                <b class="text-[13px]">{{ t(`alerts.prefs.${key}.title`) }}</b>
                <span class="block text-[12px] text-ink-2">{{
                    t(`alerts.prefs.${key}.description`)
                }}</span>
            </span>
        </label>
        <p class="text-[11.5px] text-ink-3">{{ t('alerts.emailNote') }}</p>
    </div>
</template>
