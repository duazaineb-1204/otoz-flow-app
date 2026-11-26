<script setup lang="ts">
import { Form, Head, Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import ProfileController from '@/actions/App/Http/Controllers/Settings/ProfileController';
import DeleteUser from '@/components/DeleteUser.vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { send } from '@/routes/verification';

defineOptions({ inheritAttrs: false });

const { t } = useI18n();

type Props = {
    mustVerifyEmail: boolean;
    status?: string;
};

defineProps<Props>();

const page = usePage();
const user = computed(() => page.props.auth.user);
</script>

<template>
    <Head :title="t('profilePage.head')" />

    <h1 class="sr-only">{{ t('profilePage.head') }}</h1>

    <div class="flex flex-col space-y-6">
        <Heading
            variant="small"
            :title="t('profilePage.title')"
            :description="t('profilePage.description')"
        />

        <Form
            v-bind="ProfileController.update.form()"
            class="space-y-6"
            v-slot="{ errors, processing, recentlySuccessful }"
        >
            <div class="grid gap-2">
                <Label for="name">{{ t('profilePage.name') }}</Label>
                <Input
                    id="name"
                    class="mt-1 block w-full"
                    name="name"
                    :default-value="user.name"
                    required
                    autocomplete="name"
                    :placeholder="t('profilePage.name')"
                />
                <InputError class="mt-2" :message="errors.name" />
            </div>

            <div class="grid gap-2">
                <Label for="email">{{ t('profilePage.email') }}</Label>
                <Input
                    id="email"
                    type="email"
                    class="mt-1 block w-full"
                    name="email"
                    :default-value="user.email"
                    required
                    autocomplete="username"
                    :placeholder="t('profilePage.email')"
                />
                <InputError class="mt-2" :message="errors.email" />
            </div>

            <div class="grid grid-cols-2 gap-4 max-[620px]:grid-cols-1">
                <div class="grid gap-2">
                    <Label for="office">{{ t('teamPage.office') }}</Label>
                    <select
                        id="office"
                        name="office"
                        class="h-9 rounded-md border border-input bg-transparent px-3 text-sm"
                        :value="(user.office as string | null) ?? ''"
                    >
                        <option value="">—</option>
                        <option value="japan">
                            {{ t('teamPage.offices.japan') }}
                        </option>
                        <option value="pakistan">
                            {{ t('teamPage.offices.pakistan') }}
                        </option>
                    </select>
                    <InputError :message="errors.office" />
                </div>
                <div class="grid gap-2">
                    <Label for="title">{{ t('teamPage.role') }}</Label>
                    <Input
                        id="title"
                        name="title"
                        maxlength="60"
                        :default-value="(user.title as string | null) ?? ''"
                    />
                    <InputError :message="errors.title" />
                </div>
            </div>

            <div v-if="mustVerifyEmail && !user.email_verified_at">
                <p class="-mt-4 text-sm text-muted-foreground">
                    {{ t('profilePage.unverified') }}
                    <Link
                        :href="send()"
                        as="button"
                        class="text-foreground underline decoration-neutral-300 underline-offset-4 transition-colors duration-300 ease-out hover:decoration-current! dark:decoration-neutral-500"
                    >
                        {{ t('profilePage.resend') }}
                    </Link>
                </p>

                <div
                    v-if="status === 'verification-link-sent'"
                    class="mt-2 text-sm font-medium text-green-600"
                >
                    {{ t('profilePage.sent') }}
                </div>
            </div>

            <div class="flex items-center gap-4">
                <Button
                    :disabled="processing"
                    data-test="update-profile-button"
                    >{{ t('profilePage.save') }}</Button
                >

                <Transition
                    enter-active-class="transition ease-in-out"
                    enter-from-class="opacity-0"
                    leave-active-class="transition ease-in-out"
                    leave-to-class="opacity-0"
                >
                    <p
                        v-show="recentlySuccessful"
                        class="text-sm text-neutral-600"
                    >
                        {{ t('profilePage.saved') }}
                    </p>
                </Transition>
            </div>
        </Form>
    </div>

    <DeleteUser />
</template>
