<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import { computed } from 'vue';
import InvitationController from '@/actions/App/Http/Controllers/Auth/InvitationController';
import InputError from '@/components/InputError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';

defineOptions({
    inheritAttrs: false,
    layout: {
        title: 'Join OTOZ Flow',
        description: 'You were invited. Choose your name and a password.',
    },
});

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
    <Head title="Join OTOZ Flow" />

    <Form
        v-bind="InvitationController.store.form(token)"
        :reset-on-success="['password', 'password_confirmation']"
        v-slot="{ errors, processing }"
        class="flex flex-col gap-6"
    >
        <div class="grid gap-6">
            <div class="grid gap-2">
                <Label for="email">Email address</Label>
                <Input
                    id="email"
                    type="email"
                    :default-value="email"
                    readonly
                    disabled
                    autocomplete="username"
                />
                <p class="text-xs text-muted-foreground">
                    This is the address you were invited with.
                </p>
            </div>

            <div class="grid gap-2">
                <Label for="name">Name</Label>
                <Input
                    id="name"
                    name="name"
                    type="text"
                    :default-value="name ?? ''"
                    required
                    autofocus
                    autocomplete="name"
                    placeholder="Full name"
                />
                <InputError :message="errors.name" />
            </div>

            <div class="grid gap-2">
                <Label for="password">Password</Label>
                <PasswordInput
                    id="password"
                    name="password"
                    required
                    autocomplete="new-password"
                    placeholder="Password"
                />
                <InputError :message="errors.password" />
            </div>

            <div class="grid gap-2">
                <Label for="password_confirmation">Confirm password</Label>
                <PasswordInput
                    id="password_confirmation"
                    name="password_confirmation"
                    required
                    autocomplete="new-password"
                    placeholder="Confirm password"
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
                Join OTOZ Flow
            </Button>
        </div>

        <p class="text-center text-xs text-muted-foreground">
            This link works once and expires on {{ expiresOn }}.
        </p>
    </Form>
</template>
