<script setup lang="ts">
import { Link, router, usePage, usePoll } from '@inertiajs/vue3';
import { useEventListener, useMediaQuery } from '@vueuse/core';
import { Sparkles } from 'lucide-vue-next';
import { computed, onUnmounted, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import CarDrawer from '@/components/car/CarDrawer.vue';
import AddCarDialog from '@/components/cars/AddCarDialog.vue';
import ToastHost from '@/components/flow/ToastHost.vue';
import AppRail from '@/components/shell/AppRail.vue';
import AppTabBar from '@/components/shell/AppTabBar.vue';
import AppTopBar from '@/components/shell/AppTopBar.vue';
import CommandPalette from '@/components/shell/CommandPalette.vue';
import NewTaskDialog from '@/components/tasks/NewTaskDialog.vue';
import { useAddCar } from '@/composables/useAddCar';
import { useToast } from '@/composables/useToast';
import { ALERT_POLL } from '@/lib/alerts';
import { copilot } from '@/routes';

/**
 * The signed-in app shell (design `.app`): rail on the left (232px, or 68px
 * collapsed), top bar, scrolling page. At ≤820px the rail becomes an
 * overlay and a tab bar appears at the bottom.
 */
const page = usePage();

// Near real time alerts: every 30 seconds reload only the shared alert
// state (bell, rail badge, Today). Inertia pauses the poll while the tab
// is hidden and resumes it when the tab is shown again.
usePoll(ALERT_POLL.interval, ALERT_POLL.request, ALERT_POLL.options);

const phone = useMediaQuery('(max-width: 820px)');
const collapsed = ref(page.props.railCollapsed);
const railOpen = ref(false);

function toggleMenu(): void {
    if (phone.value) {
        railOpen.value = !railOpen.value;

        return;
    }

    collapsed.value = !collapsed.value;
    document.cookie = `rail_collapsed=${collapsed.value};path=/;max-age=${365 * 24 * 60 * 60};SameSite=Lax`;
}

// Close the phone menu after navigating, and when leaving phone width.
const stopListening = router.on('navigate', () => (railOpen.value = false));
onUnmounted(stopListening);
watch(phone, (isPhone) => !isPhone && (railOpen.value = false));

const showRail = computed(() => !phone.value || railOpen.value);

// A server flash message ({key, params}) becomes a toast. A `stage`
// param is a stage key, shown by its name.
const { t } = useI18n();
const { show } = useToast();

watch(
    () => page.props.flash?.toast,
    (toast) => {
        if (!toast) {
            return;
        }

        const params = { ...(toast.params ?? {}) };

        if (typeof params.stage === 'string') {
            params.stage = t(`stages.${params.stage}`);
        }

        show(t(toast.key, params));
    },
    { immediate: true },
);

// "n" opens Add Car (design), unless typing in a field or a dialog is open.
const { openAddCar, isOpen: addCarOpen } = useAddCar();

useEventListener(document, 'keydown', (event: KeyboardEvent) => {
    const target = event.target as HTMLElement | null;
    const typing = !!target?.closest(
        'input, textarea, select, [contenteditable="true"]',
    );

    if (
        event.key === 'n' &&
        !event.ctrlKey &&
        !event.metaKey &&
        !event.altKey &&
        !typing &&
        !addCarOpen.value &&
        !document.querySelector('[role="dialog"]')
    ) {
        event.preventDefault();
        openAddCar();
    }
});
</script>

<template>
    <div
        :class="[
            'grid h-dvh',
            phone
                ? 'grid-cols-1'
                : collapsed
                  ? 'grid-cols-[68px_1fr]'
                  : 'grid-cols-[232px_1fr]',
        ]"
    >
        <a
            href="#main"
            class="sr-only focus:not-sr-only focus:fixed focus:top-2 focus:left-2 focus:z-[60] focus:rounded-lg focus:bg-surface focus:px-3 focus:py-2 focus:text-[13px] focus:font-semibold focus:shadow-card"
            >{{ t('a11y.skip') }}</a
        >
        <AppRail
            v-if="showRail"
            :collapsed="collapsed"
            :phone="phone"
            :class="phone && 'fixed inset-y-0 left-0 z-50 h-dvh w-[270px]'"
            @close="railOpen = false"
        />
        <div
            v-if="phone && railOpen"
            class="fixed inset-0 z-[49] bg-[rgba(9,18,30,.42)]"
            aria-hidden="true"
            @click="railOpen = false"
        />

        <div class="flex min-h-0 min-w-0 flex-col">
            <AppTopBar
                :menu-expanded="phone ? railOpen : !collapsed"
                :phone="phone"
                :collapsed="collapsed"
                @toggle-menu="toggleMenu"
            />
            <main id="main" tabindex="-1" class="min-h-0 flex-1 overflow-auto">
                <div
                    class="mx-auto flex max-w-[1360px] flex-col gap-[18px] px-6 pt-[22px] pb-10 max-[820px]:px-3.5 max-[820px]:pt-4 max-[820px]:pb-[90px]"
                >
                    <slot />
                </div>
            </main>
        </div>
    </div>

    <AppTabBar @open-menu="railOpen = true" />
    <AddCarDialog />
    <NewTaskDialog />
    <Link
        v-if="!page.url.startsWith('/copilot')"
        :href="copilot()"
        class="fixed right-5 bottom-5 z-40 flex items-center gap-1.5 rounded-full bg-navy px-4 py-2.5 text-[13px] font-semibold text-navy-ink shadow-card hover:opacity-90 max-[620px]:hidden"
        data-test="ask-copilot"
        ><Sparkles class="size-4" />{{ t('copilot.ask') }}</Link
    >
    <CommandPalette />
    <CarDrawer />
    <ToastHost />
</template>
