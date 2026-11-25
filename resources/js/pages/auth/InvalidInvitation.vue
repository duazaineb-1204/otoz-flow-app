<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { computed } from 'vue';
import TextLink from '@/components/TextLink.vue';
import { login } from '@/routes';

defineOptions({
    inheritAttrs: false,
    layout: {
        title: "This invitation can't be used",
        description: 'Ask the admin who invited you to send a new link.',
    },
});

const props = defineProps<{
    reason: 'not_found' | 'expired' | 'accepted' | 'revoked';
}>();

const message = computed(
    () =>
        ({
            not_found:
                'We could not find this invitation. Check that you opened the whole link from the email.',
            expired:
                'This invitation expired. Invitations are valid for 7 days.',
            accepted:
                'This invitation was already used to create an account. Sign in instead.',
            revoked:
                'This invitation was cancelled, or a newer one was sent to the same address.',
        })[props.reason],
);
</script>

<template>
    <Head title="Invitation" />

    <div class="flex flex-col gap-6 text-center">
        <p
            class="text-sm text-muted-foreground"
            :data-test="`invitation-${reason}`"
        >
            {{ message }}
        </p>

        <TextLink :href="login()" class="text-sm">Go to sign in</TextLink>
    </div>
</template>
