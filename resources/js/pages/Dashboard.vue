<script setup lang="ts">
import { Head, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import PageHeader from '@/components/flow/PageHeader.vue';

/**
 * Today (design `#today`). The work queue, tiles and cards arrive with the
 * board and Intercom (PLAN.md step 23); for now it greets the user.
 */
const { t, locale } = useI18n();
const page = usePage();

const firstName = computed(() => page.props.auth.user.name.split(' ')[0]);

const greetingKey = computed(() => {
    const hour = new Date().getHours();

    if (hour < 12) {
        return 'today.morning';
    }

    return hour < 18 ? 'today.afternoon' : 'today.evening';
});

const dateLine = computed(() =>
    new Date().toLocaleDateString(locale.value === 'ja' ? 'ja-JP' : 'en-GB', {
        weekday: 'long',
        day: 'numeric',
        month: 'long',
    }),
);
</script>

<template>
    <Head :title="t('nav.today')" />

    <PageHeader
        :eyebrow="dateLine"
        :title="t(greetingKey, { name: firstName })"
    />

    <section
        class="rounded-xl bg-surface px-4 py-[22px] text-center text-ink-3 shadow-card"
    >
        {{ t('today.empty') }}
    </section>
</template>
