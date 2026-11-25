<script setup lang="ts">
import { Form, Head, setLayoutProps } from '@inertiajs/vue3';
import { computed, watchEffect } from 'vue';
import { useI18n } from 'vue-i18n';
import InvitationController from '@/actions/App/Http/Controllers/Auth/InvitationController';
import InputError from '@/components/InputError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';

defineOptions({ inheritAttrs: false });

const { t } = useI18n();

watchEffect(() =>
    setLayoutProps({
        title: t('auth.invitation.title'),
        description: t('auth.invitation.description'),
    }),
);

const props = defineProps<{
    token: string;
    email: string;
    name: string | null;
    expiresAt: string;
}>();

const expiresOn = computed(() =>
    new Date(props.expiresAt).toLocaleDateString(undefined, {
        day: 'numeric',
        month: 'long',
        year: 'numeric',
    }),
);
</script>

<template>
    <Head :title="t('auth.invitation.title')" />

    <Form
        v-bind="InvitationController.store.form(token)"
        :reset-on-success="['password', 'password_confirmation']"
        v-slot="{ errors, processing }"
        class="flex flex-col gap-6"
    >
        <div class="grid gap-6">
            <div class="grid gap-2">
                <Label for="email">{{ t('auth.email') }}</Label>
                <Input
                    id="email"
                    type="email"
                    :default-value="email"
                    readonly
                    disabled
                    autocomplete="username"
                />
                <p class="text-xs text-muted-foreground">
                    {{ t('auth.invitation.emailHelp') }}
                </p>
            </div>

            <div class="grid gap-2">
                <Label for="name">{{ t('auth.name') }}</Label>
                <Input
                    id="name"
                    name="name"
                    type="text"
                    :default-value="name ?? ''"
                    required
                    autofocus
                    autocomplete="name"
                    :placeholder="t('auth.fullName')"
                />
                <InputError :message="errors.name" />
            </div>

            <div class="grid gap-2">
                <Label for="password">{{ t('auth.password') }}</Label>
                <PasswordInput
                    id="password"
                    name="password"
                    required
                    autocomplete="new-password"
                    :placeholder="t('auth.password')"
                />
                <InputError :message="errors.password" />
            </div>

            <div class="grid gap-2">
                <Label for="password_confirmation">{{
                    t('auth.confirmPassword')
                }}</Label>
                <PasswordInput
                    id="password_confirmation"
                    name="password_confirmation"
                    required
                    autocomplete="new-password"
                    :placeholder="t('auth.confirmPassword')"
                />
                <InputError :message="errors.password_confirmation" />
            </div>

            <Button
                type="submit"
                class="mt-2 w-full"
                :disabled="processing"
                data-test="accept-invitation-button"
            >
                <Spinner v-if="processing" />
                {{ t('auth.invitation.title') }}
            </Button>
        </div>

        <p class="text-center text-xs text-muted-foreground">
            {{ t('auth.invitation.expires', { date: expiresOn }) }}
        </p>
    </Form>
</template>
