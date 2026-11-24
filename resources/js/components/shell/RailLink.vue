<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import { useCurrentUrl } from '@/composables/useCurrentUrl';
import type { RailItem } from '@/types';

const props = defineProps<{
    item: RailItem;
    collapsed: boolean;
}>();

const { t } = useI18n();
const { isCurrentOrParentUrl } = useCurrentUrl();

const label = computed(() => t(props.item.labelKey));
const current = computed(
    () => props.item.href !== null && isCurrentOrParentUrl(props.item.href),
);
const title = computed(() => {
    if (props.item.href === null) {
        return `${label.value} · ${t('shell.comingSoon')}`;
    }

    return props.collapsed ? label.value : undefined;
});

const base =
    'flex w-full items-center gap-2.5 rounded-[9px] px-2.5 py-2 text-left text-[#dbe5f2] no-underline';
</script>

<template>
    <Link
        v-if="item.href !== null"
        :href="item.href"
        :aria-current="current ? 'page' : undefined"
        :title="title"
        :class="[
            base,
            'hover:bg-white/[0.07] aria-[current=page]:bg-white aria-[current=page]:font-semibold aria-[current=page]:text-[#0f2540] dark:aria-[current=page]:bg-[#22324a] dark:aria-[current=page]:text-white',
            collapsed && 'justify-center',
        ]"
        :data-test="`rail-${item.key}`"
    >
        <component
            :is="item.icon"
            class="size-[18px] shrink-0"
            aria-hidden="true"
        />
        <span v-if="!collapsed" class="truncate">{{ label }}</span>
        <span v-else class="sr-only">{{ label }}</span>
        <span
            v-if="!collapsed && item.count"
            :class="[
                'ml-auto rounded-full px-[7px] py-px text-[11px] tabular-nums',
                item.hot ? 'bg-hot text-white' : 'bg-white/[0.14]',
            ]"
            >{{ item.count }}</span
        >
    </Link>
    <span
        v-else
        role="link"
        aria-disabled="true"
        :title="title"
        :class="[
            base,
            'cursor-not-allowed opacity-45',
            collapsed && 'justify-center',
        ]"
        :data-test="`rail-${item.key}`"
    >
        <component
            :is="item.icon"
            class="size-[18px] shrink-0"
            aria-hidden="true"
        />
        <span v-if="!collapsed" class="truncate">{{ label }}</span>
        <span v-else class="sr-only">{{ label }}</span>
    </span>
</template>
