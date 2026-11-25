<script setup lang="ts">
import { Head, setLayoutProps } from '@inertiajs/vue3';
import { computed, watchEffect } from 'vue';
import { useI18n } from 'vue-i18n';
import TextLink from '@/components/TextLink.vue';
import { login } from '@/routes';

defineOptions({ inheritAttrs: false });

const { t } = useI18n();

watchEffect(() =>
    setLayoutProps({
        title: t('auth.invalid.title'),
        description: t('auth.invalid.description'),
    }),
);

const props = defineProps<{
    reason: 'not_found' | 'expired' | 'accepted' | 'revoked';
}>();

const message = computed(() =>
    t(
        {
            not_found: 'auth.invalid.notFound',
            expired: 'auth.invalid.expired',
            accepted: 'auth.invalid.accepted',
            revoked: 'auth.invalid.revoked',
        }[props.reason],
    ),
);
</script>

<template>
    <Head :title="t('auth.invalid.head')" />

    <div class="flex flex-col gap-6 text-center">
        <p
            class="text-sm text-muted-foreground"
            :data-test="`invitation-${reason}`"
        >
            {{ message }}
        </p>

        <TextLink :href="login()" class="text-sm">{{
            t('auth.invalid.signIn')
        }}</TextLink>
    </div>
</template>
