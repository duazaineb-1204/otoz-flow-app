<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import TeamInvitationController from '@/actions/App/Http/Controllers/Settings/TeamInvitationController';
import TeamMemberController from '@/actions/App/Http/Controllers/Settings/TeamMemberController';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

defineOptions({ inheritAttrs: false });

const { t } = useI18n();

type Member = {
    id: number;
    name: string;
    email: string;
    isAdmin: boolean;
    isActive: boolean;
    isMe: boolean;
    canDeactivate: boolean;
    canReactivate: boolean;
};

type Invitation = {
    id: number;
    email: string;
    name: string | null;
    isAdmin: boolean;
    status: 'pending' | 'expired';
    invitedBy: string | null;
    expiresAt: string;
};

const props = defineProps<{
    members: Member[];
    invitations: Invitation[];
    status?: string;
}>();

const statusMessage = computed(() => {
    const key = {
        'invitation-sent': 'teamSettings.status.sent',
        'invitation-revoked': 'teamSettings.status.revoked',
        'member-deactivated': 'teamSettings.status.deactivated',
        'member-reactivated': 'teamSettings.status.reactivated',
    }[props.status ?? ''];

    return key ? t(key) : null;
});

const formatDate = (iso: string) =>
    new Date(iso).toLocaleDateString(undefined, {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
    });
</script>

<template>
    <Head :title="t('teamSettings.head')" />

    <h1 class="sr-only">{{ t('teamSettings.head') }}</h1>

    <p
        v-if="statusMessage"
        role="status"
        class="text-sm font-medium text-green-600"
        data-test="team-status"
    >
        {{ statusMessage }}
    </p>

    <div class="flex flex-col space-y-6">
        <Heading
            variant="small"
            :title="t('teamSettings.inviteTitle')"
            :description="t('teamSettings.inviteDescription')"
        />

        <Form
            v-bind="TeamInvitationController.store.form()"
            reset-on-success
            :options="{ preserveScroll: true }"
            class="space-y-6"
            v-slot="{ errors, processing }"
        >
            <div class="grid gap-2">
                <Label for="invite-email">{{ t('auth.email') }}</Label>
                <Input
                    id="invite-email"
                    name="email"
                    type="email"
                    required
                    placeholder="name@company.com"
                />
                <InputError :message="errors.email" />
            </div>

            <div class="grid gap-2">
                <Label for="invite-name">{{
                    t('teamSettings.nameOptional')
                }}</Label>
                <Input
                    id="invite-name"
                    name="name"
                    type="text"
                    :placeholder="t('teamSettings.namePlaceholder')"
                />
                <InputError :message="errors.name" />
            </div>

            <Label for="invite-admin" class="flex items-center gap-3">
                <Checkbox id="invite-admin" name="is_admin" value="1" />
                <span>{{ t('teamSettings.adminCheck') }}</span>
            </Label>

            <Button :disabled="processing" data-test="send-invitation-button">
                {{ t('teamSettings.send') }}
            </Button>
        </Form>
    </div>

    <div class="flex flex-col space-y-4">
        <Heading
            variant="small"
            :title="t('teamSettings.pendingTitle')"
            :description="t('teamSettings.pendingDescription')"
        />

        <p
            v-if="invitations.length === 0"
            class="text-sm text-muted-foreground"
        >
            {{ t('teamSettings.noOpen') }}
        </p>

        <ul v-else class="divide-y rounded-lg border">
            <li
                v-for="invitation in invitations"
                :key="invitation.id"
                class="flex flex-wrap items-center justify-between gap-3 p-3"
                :data-test="`invitation-${invitation.id}`"
            >
                <div class="min-w-0">
                    <p class="truncate text-sm font-medium">
                        {{ invitation.name ?? invitation.email }}
                        <Badge
                            v-if="invitation.isAdmin"
                            variant="secondary"
                            class="ml-1"
                            >{{ t('teamSettings.admin') }}</Badge
                        >
                    </p>
                    <p class="truncate text-xs text-muted-foreground">
                        <template v-if="invitation.name"
                            >{{ invitation.email }} ·
                        </template>
                        <span
                            v-if="invitation.status === 'expired'"
                            class="text-red-600"
                            >{{
                                t('teamSettings.expired', {
                                    date: formatDate(invitation.expiresAt),
                                })
                            }}</span
                        >
                        <span v-else>{{
                            t('teamSettings.expires', {
                                date: formatDate(invitation.expiresAt),
                            })
                        }}</span>
                        <template v-if="invitation.invitedBy">
                            ·
                            {{
                                t('teamSettings.invitedBy', {
                                    name: invitation.invitedBy,
                                })
                            }}</template
                        >
                    </p>
                </div>

                <div class="flex gap-2">
                    <Form
                        v-bind="
                            TeamInvitationController.resend.form(invitation.id)
                        "
                        :options="{ preserveScroll: true }"
                        v-slot="{ processing }"
                    >
                        <Button
                            size="sm"
                            variant="outline"
                            :disabled="processing"
                        >
                            {{ t('teamSettings.sendAgain') }}
                        </Button>
                    </Form>
                    <Form
                        v-if="invitation.status === 'pending'"
                        v-bind="
                            TeamInvitationController.destroy.form(invitation.id)
                        "
                        :options="{ preserveScroll: true }"
                        v-slot="{ processing }"
                    >
                        <Button
                            size="sm"
                            variant="ghost"
                            :disabled="processing"
                        >
                            {{ t('teamSettings.cancel') }}
                        </Button>
                    </Form>
                </div>
            </li>
        </ul>
    </div>

    <div class="flex flex-col space-y-4">
        <Heading
            variant="small"
            :title="t('teamSettings.peopleTitle')"
            :description="t('teamSettings.peopleDescription')"
        />

        <ul class="divide-y rounded-lg border">
            <li
                v-for="member in members"
                :key="member.id"
                class="flex flex-wrap items-center justify-between gap-3 p-3"
                :data-test="`member-${member.id}`"
            >
                <div class="min-w-0">
                    <p
                        class="truncate text-sm font-medium"
                        :class="{ 'text-muted-foreground': !member.isActive }"
                    >
                        {{ member.name }}
                        <span v-if="member.isMe" class="font-normal">{{
                            t('teamSettings.you')
                        }}</span>
                        <Badge
                            v-if="member.isAdmin"
                            variant="secondary"
                            class="ml-1"
                            >{{ t('teamSettings.admin') }}</Badge
                        >
                        <Badge
                            v-if="!member.isActive"
                            variant="outline"
                            class="ml-1"
                            >{{ t('teamSettings.noAccess') }}</Badge
                        >
                    </p>
                    <p class="truncate text-xs text-muted-foreground">
                        {{ member.email }}
                    </p>
                </div>

                <Dialog v-if="member.canDeactivate">
                    <DialogTrigger as-child>
                        <Button size="sm" variant="outline">{{
                            t('teamSettings.removeAccess')
                        }}</Button>
                    </DialogTrigger>
                    <DialogContent>
                        <Form
                            v-bind="
                                TeamMemberController.deactivate.form(member.id)
                            "
                            :options="{ preserveScroll: true }"
                            class="space-y-6"
                            v-slot="{ processing }"
                        >
                            <DialogHeader class="space-y-3">
                                <DialogTitle>{{
                                    t('teamSettings.removeTitle', {
                                        name: member.name,
                                    })
                                }}</DialogTitle>
                                <DialogDescription>
                                    {{ t('teamSettings.removeDescription') }}
                                </DialogDescription>
                            </DialogHeader>
                            <DialogFooter class="gap-2">
                                <DialogClose as-child>
                                    <Button variant="secondary">{{
                                        t('teamSettings.keepAccess')
                                    }}</Button>
                                </DialogClose>
                                <Button
                                    type="submit"
                                    variant="destructive"
                                    :disabled="processing"
                                    :data-test="`confirm-deactivate-${member.id}`"
                                >
                                    {{ t('teamSettings.removeAccess') }}
                                </Button>
                            </DialogFooter>
                        </Form>
                    </DialogContent>
                </Dialog>

                <Form
                    v-if="member.canReactivate"
                    v-bind="TeamMemberController.reactivate.form(member.id)"
                    :options="{ preserveScroll: true }"
                    v-slot="{ processing }"
                >
                    <Button size="sm" variant="outline" :disabled="processing">
                        {{ t('teamSettings.restoreAccess') }}
                    </Button>
                </Form>
            </li>
        </ul>
    </div>
</template>
