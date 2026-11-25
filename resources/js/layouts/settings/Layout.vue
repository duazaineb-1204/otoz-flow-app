<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import PageHeader from '@/components/flow/PageHeader.vue';
import { useCurrentUrl } from '@/composables/useCurrentUrl';
import { toUrl } from '@/lib/utils';
import { settings as alertSettings } from '@/routes/alerts';
import { edit as editAppearance } from '@/routes/appearance';
import { index as lookupsIndex } from '@/routes/lookups';
import { edit as editProfile } from '@/routes/profile';
import { edit as editSecurity } from '@/routes/security';
import { index as teamIndex } from '@/routes/team';
import type { NavItem } from '@/types';

/**
 * Settings = the design's Account page: Profile, Sign-in & security,
 * Language & look, and (admins) Team access, as tabs.
 */
const { t } = useI18n();
const page = usePage();
const { isCurrentOrParentUrl } = useCurrentUrl();

// Team access is admin-only; the server enforces it too.
const tabs = computed<NavItem[]>(() => [
    { title: t('settings.profile'), href: editProfile() },
    { title: t('settings.security'), href: editSecurity() },
    { title: t('settings.look'), href: editAppearance() },
    { title: t('settings.alerts'), href: alertSettings() },
    ...(page.props.auth.can.manageTeam
        ? [{ title: t('settings.team'), href: teamIndex() }]
        : []),
    ...(page.props.auth.can.manageLookups
        ? [{ title: t('settings.lists'), href: lookupsIndex() }]
        : []),
]);

// Lists has a table; the other settings are narrow forms.
const wide = computed(() => isCurrentOrParentUrl(lookupsIndex()));
</script>

<template>
    <PageHeader
        :title="t('nav.account')"
        :description="t('settings.description')"
    />

    <nav
        :aria-label="t('nav.account')"
        class="-mt-1 flex gap-0.5 overflow-x-auto border-b border-line"
    >
        <Link
            v-for="tab in tabs"
            :key="toUrl(tab.href)"
            :href="tab.href"
            :aria-current="isCurrentOrParentUrl(tab.href) ? 'page' : undefined"
            class="border-b-2 border-transparent px-2.5 py-[9px] font-semibold whitespace-nowrap text-ink-2 no-underline hover:text-ink aria-[current=page]:border-navy aria-[current=page]:text-ink"
        >
            {{ tab.title }}
        </Link>
    </nav>

    <section
        :class="[
            'space-y-12 rounded-2xl bg-surface p-5 shadow-card',
            wide ? 'max-w-none' : 'max-w-xl',
        ]"
    >
        <slot />
    </section>
</template>
