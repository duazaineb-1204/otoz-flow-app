<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import MessagesController from '@/actions/App/Http/Controllers/MessagesController';
import PageHeader from '@/components/flow/PageHeader.vue';
import Pill from '@/components/flow/Pill.vue';
import { Button } from '@/components/ui/button';
import { useInitials } from '@/composables/useInitials';
import { useNewTask } from '@/composables/useNewTask';
import { messages } from '@/routes';

defineOptions({ inheritAttrs: false });

/**
 * Team (PLAN.md 2.2): people by office with role, online state and what
 * they are working on; Assign task.
 */
type Person = {
    id: number;
    name: string;
    title: string | null;
    office: 'japan' | 'pakistan' | null;
    admin: boolean;
    online: boolean;
    cars: number;
    tasks: number;
};

const props = defineProps<{ people: Person[] }>();

const { t } = useI18n();
const { getInitials } = useInitials();
const { openNewTask } = useNewTask();

const offices = computed(() =>
    (['japan', 'pakistan', null] as const)
        .map((office) => ({
            office,
            people: props.people.filter((p) => p.office === office),
        }))
        .filter((group) => group.people.length > 0),
);
</script>

<template>
    <Head :title="t('nav.team')" />

    <div class="flex flex-col gap-4 px-6 py-5 max-[620px]:px-4">
        <PageHeader
            :title="t('nav.team')"
            :description="t('teamPage.subtitle')"
        >
            <template #actions>
                <Button variant="secondary" as-child>
                    <Link :href="messages()">{{ t('messages.title') }}</Link>
                </Button>
            </template>
        </PageHeader>

        <section
            v-for="group in offices"
            :key="group.office ?? 'none'"
            class="rounded-2xl bg-surface px-4 py-3.5 shadow-card"
            :data-test="`office-${group.office ?? 'none'}`"
        >
            <h2 class="mb-2 text-[15px] font-[650]">
                {{
                    group.office
                        ? t(`teamPage.offices.${group.office}`)
                        : t('teamPage.noOffice')
                }}
            </h2>
            <ul>
                <li
                    v-for="person in group.people"
                    :key="person.id"
                    class="flex flex-wrap items-center gap-3 border-t border-line py-2.5 first:border-t-0"
                >
                    <span
                        class="relative grid size-9 place-items-center rounded-full bg-navy text-[12px] font-bold text-navy-ink"
                    >
                        {{ getInitials(person.name) }}
                        <span
                            class="absolute right-0 bottom-0 size-2.5 rounded-full border-2 border-surface"
                            :class="person.online ? 'bg-ok' : 'bg-line-2'"
                            :aria-label="
                                person.online
                                    ? t('teamPage.online')
                                    : t('teamPage.away')
                            "
                        />
                    </span>
                    <span class="min-w-0 flex-1 text-[13px]">
                        <b>{{ person.name }}</b>
                        <Pill v-if="person.admin" tone="navy" class="ml-1">{{
                            t('teamPage.admin')
                        }}</Pill>
                        <span class="block text-[12px] text-ink-2">
                            {{ person.title ?? t('teamPage.noTitle') }} ·
                            {{
                                t('teamPage.work', {
                                    cars: person.cars,
                                    tasks: person.tasks,
                                })
                            }}
                        </span>
                    </span>
                    <Button
                        size="sm"
                        variant="secondary"
                        @click="
                            router.post(
                                MessagesController.direct.url({
                                    person: person.id,
                                }),
                            )
                        "
                        >{{ t('teamPage.message') }}</Button
                    >
                    <Button
                        size="sm"
                        variant="secondary"
                        @click="openNewTask({ assignees: [person.id] })"
                        >{{ t('teamPage.assign') }}</Button
                    >
                </li>
            </ul>
        </section>
        <p class="text-[11.5px] text-ink-3">{{ t('teamPage.note') }}</p>
    </div>
</template>
