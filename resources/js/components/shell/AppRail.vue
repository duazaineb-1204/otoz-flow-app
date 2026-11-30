<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { X } from 'lucide-vue-next';
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import BrandMark from '@/components/shell/BrandMark.vue';
import RailLink from '@/components/shell/RailLink.vue';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import UserMenuContent from '@/components/UserMenuContent.vue';
import { useAlertState } from '@/composables/useAlertState';
import { useInitials } from '@/composables/useInitials';
import { useRailNav } from '@/composables/useRailNav';
import { dashboard } from '@/routes';

/**
 * Left rail (design `.rail`): navy, grouped navigation, the signed-in user
 * at the bottom. Collapses to icons on desktop; on phones it opens over the
 * page from the menu button or the tab bar's "More".
 */
const props = defineProps<{
    collapsed: boolean;
    phone: boolean;
}>();

const emit = defineEmits<{ close: [] }>();

const { t } = useI18n();
const page = usePage();
const { getInitials } = useInitials();

const user = computed(() => page.props.auth.user);
// The shared alert state: the same unread value as the bell and Today.
const { unread } = useAlertState();

// Count badges (design): from the shared railCounts prop, and the unread
// alerts (in red, "hot") from the shared alert state.
const groups = computed(() => {
    const counts: Record<string, number> = {
        ...((page.props.railCounts ?? {}) as Record<string, number>),
        alerts: unread.value,
    };

    return useRailNav().map((group) => ({
        ...group,
        items: group.items.map((item) => ({
            ...item,
            count: counts[item.key] || undefined,
            hot: item.key === 'alerts',
        })),
    }));
});
const iconOnly = computed(() => props.collapsed && !props.phone);
</script>

<template>
    <aside
        :aria-label="t('shell.mainNav')"
        class="flex min-h-0 flex-col border-r border-line bg-rail text-[#dbe5f2]"
        data-test="rail"
    >
        <div class="flex items-center">
            <Link
                :href="dashboard()"
                class="flex items-center gap-2.5 px-4 pt-4 pb-3 text-white no-underline"
            >
                <BrandMark />
                <b v-if="!iconOnly" class="text-[17px] tracking-[-0.01em]"
                    >OTOZ Flow</b
                >
            </Link>
            <button
                v-if="phone"
                type="button"
                class="mr-2 ml-auto grid size-9 place-items-center rounded-[9px] text-[#dbe5f2] hover:bg-white/10"
                :aria-label="t('shell.closeMenu')"
                @click="emit('close')"
            >
                <X class="size-[18px]" />
            </button>
        </div>

        <nav
            class="flex flex-1 flex-col gap-0.5 overflow-auto px-2.5 pt-1 pb-2.5"
        >
            <template v-for="group in groups" :key="group.labelKey">
                <div
                    v-if="!iconOnly"
                    class="px-2 pt-3.5 pb-1.5 text-[10.5px] tracking-[0.08em] text-[#8ea3bd] uppercase"
                >
                    {{ t(group.labelKey) }}
                </div>
                <div v-else class="mx-2 my-2 border-t border-white/10" />
                <RailLink
                    v-for="item in group.items"
                    :key="item.key"
                    :item="item"
                    :collapsed="iconOnly"
                />
            </template>
        </nav>

        <DropdownMenu v-if="user">
            <DropdownMenuTrigger
                class="flex w-full items-center gap-2.5 border-t border-white/10 px-3.5 py-3 text-left hover:bg-white/[0.05]"
                :aria-label="t('shell.yourAccount')"
                data-test="rail-user"
            >
                <span
                    aria-hidden="true"
                    class="grid size-7 shrink-0 place-items-center rounded-full bg-[#2a3d55] text-[11px] font-bold text-white"
                    >{{ getInitials(user.name) }}</span
                >
                <span
                    v-if="!iconOnly"
                    class="min-w-0 text-[12.5px] leading-[1.3]"
                >
                    <span class="block truncate">{{ user.name }}</span>
                    <small class="block truncate text-[#8ea3bd]">{{
                        user.title
                            ? [
                                  user.title,
                                  user.office
                                      ? t(`teamPage.offices.${user.office}`)
                                      : null,
                              ]
                                  .filter(Boolean)
                                  .join(' · ')
                            : user.is_admin
                              ? t('shell.admin')
                              : t('shell.member')
                    }}</small>
                </span>
            </DropdownMenuTrigger>
            <DropdownMenuContent side="top" align="start" class="w-56">
                <UserMenuContent :user="user" />
            </DropdownMenuContent>
        </DropdownMenu>
    </aside>
</template>
