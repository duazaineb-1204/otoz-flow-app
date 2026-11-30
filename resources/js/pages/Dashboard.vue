<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import {
    AlertTriangle,
    Clock,
    Info,
    Lock,
    Play,
    Plus,
    ScanLine,
    X,
} from 'lucide-vue-next';
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import PageHeader from '@/components/flow/PageHeader.vue';
import Pill from '@/components/flow/Pill.vue';
import StatTile from '@/components/flow/StatTile.vue';
import { Button } from '@/components/ui/button';
import { useAddCar } from '@/composables/useAddCar';
import { useAlertState } from '@/composables/useAlertState';
import { useCarDrawer } from '@/composables/useCarDrawer';
import { alertText } from '@/lib/alerts';
import type { BoardCar } from '@/lib/board';
import { nextActionText } from '@/lib/board';
import { japanToday } from '@/lib/inland';
import type { TaskRow } from '@/lib/tasks';
import { daysUntil } from '@/lib/tasks';
import { board, help, intercom, scan } from '@/routes';
import { chase as financeChase } from '@/routes/finance';

defineOptions({ inheritAttrs: false });

/**
 * Today (design `#today`): greeting and summary, critical alerts, tiles,
 * then Needs you today, Your Intercom, Waiting on others and Leaving port
 * this week.
 */
const props = defineProps<{
    summary: {
        cars: number;
        late: number;
        blocked: number;
        waiting: number;
        intercom: number;
        financeChase: number;
    };
    needsYou: BoardCar[];
    myTasks: TaskRow[];
    waiting: TaskRow[];
    leaving: {
        id: number;
        folderNo: string;
        title: string;
        vessel: string | null;
        etd: string | null;
        port: string | null;
    }[];
}>();

const { t, locale } = useI18n();
// Critical alerts from the shared alert state, so marking one read in the
// bell clears it here too.
const { critical } = useAlertState();
const { openAddCar } = useAddCar();
const { openCar } = useCarDrawer();
const page = usePage();
const today = japanToday();

const firstName = computed(() => page.props.auth.user.name.split(' ')[0]);
const greetingKey = computed(() => {
    const hour = new Date().getHours();

    return hour < 12
        ? 'today.morning'
        : hour < 18
          ? 'today.afternoon'
          : 'today.evening';
});
// Design: "FRIDAY 20 NOVEMBER · JAPAN 18:00 · PAKISTAN 14:00".
const dateLine = computed(() => {
    const lang = locale.value === 'ja' ? 'ja-JP' : 'en-GB';
    const clock = (timeZone: string) =>
        new Date().toLocaleTimeString(lang, {
            timeZone,
            hour: '2-digit',
            minute: '2-digit',
        });

    return [
        new Date().toLocaleDateString(lang, {
            weekday: 'long',
            day: 'numeric',
            month: 'long',
        }),
        `${t('today.japan')} ${clock('Asia/Tokyo')}`,
        `${t('today.pakistan')} ${clock('Asia/Karachi')}`,
    ].join(' · ');
});

// The "New layout" banner with the tour, until dismissed (per browser).
const INTRO_KEY = 'flow.introDismissed';
const showIntro = ref(true);

try {
    showIntro.value = localStorage.getItem(INTRO_KEY) !== '1';
} catch {
    // Storage blocked: keep showing the banner.
}

function dismissIntro(): void {
    showIntro.value = false;

    try {
        localStorage.setItem(INTRO_KEY, '1');
    } catch {
        // Nothing to remember it in.
    }
}

function due(task: TaskRow): string {
    const days = daysUntil(task.dueOn, today);

    return days < 0
        ? t('tasks.overdue', { days: -days })
        : days === 0
          ? t('tasks.dueToday')
          : t('tasks.inDays', { days });
}

const tiles = computed(
    () =>
        [
            {
                key: 'late',
                value: props.summary.late,
                href: board(),
                tone: 'bad',
            },
            {
                key: 'waiting',
                value: props.summary.waiting,
                href: intercom(),
                tone: 'warn',
            },
            {
                key: 'intercom',
                value: props.summary.intercom,
                href: intercom(),
                tone: 'info',
            },
            {
                key: 'financeChase',
                value: props.summary.financeChase,
                href: financeChase(),
                tone: 'ok',
            },
        ] as const,
);
</script>

<template>
    <Head :title="t('nav.today')" />

    <div class="flex flex-col gap-4 px-6 py-5 max-[620px]:px-4">
        <PageHeader
            :eyebrow="dateLine"
            :title="t(greetingKey, { name: firstName })"
            :description="
                t('today.summary', {
                    late: summary.late,
                    waiting: summary.waiting,
                    tasks: summary.intercom,
                })
            "
        >
            <template #actions>
                <Button variant="secondary" as-child>
                    <Link :href="intercom({ query: { brief: 1 } })"
                        ><Clock class="size-4" />{{ t('tasks.brief') }}</Link
                    >
                </Button>
                <Button variant="secondary" as-child>
                    <Link :href="scan()"
                        ><ScanLine class="size-4" />{{ t('today.scan') }}</Link
                    >
                </Button>
                <Button data-test="today-add-car" @click="openAddCar">
                    <Plus class="size-4" />{{ t('today.addCar') }}
                </Button>
            </template>
        </PageHeader>

        <div
            v-if="showIntro"
            class="flex items-start gap-2.5 rounded-xl bg-info-bg px-3.5 py-2.5 text-[12.5px]"
            data-test="intro-banner"
        >
            <Info class="mt-0.5 size-4 shrink-0 text-info" />
            <div class="flex-1">
                <b>{{ t('today.introTitle') }}</b> {{ t('today.introBody') }}
                <Button size="sm" variant="secondary" class="ml-1.5" as-child>
                    <Link :href="help({ query: { tour: 1 } })"
                        ><Play class="size-3.5" />{{ t('today.tour') }}</Link
                    >
                </Button>
            </div>
            <button
                type="button"
                class="rounded-md p-1 text-ink-3 hover:bg-surface"
                :aria-label="t('today.dismiss')"
                @click="dismissIntro"
            >
                <X class="size-4" />
            </button>
        </div>

        <div
            v-for="alert in critical"
            :key="alert.id"
            role="alert"
            class="flex items-start gap-2.5 rounded-xl bg-bad-bg px-3.5 py-2.5 text-[12.5px]"
            data-test="critical-banner"
        >
            <AlertTriangle class="mt-0.5 size-4 shrink-0 text-bad" />
            <div class="flex-1">
                <b
                    >{{ t(`alerts.names.${alert.type}`)
                    }}<template v-if="alert.folderNo">
                        · {{ alert.folderNo }}</template
                    ></b
                >
                {{ alertText(alert, t) }}
            </div>
            <Button
                v-if="alert.carId"
                size="sm"
                variant="secondary"
                @click="openCar(alert.carId)"
                >{{ t('alerts.open') }}</Button
            >
        </div>

        <div class="grid grid-cols-4 gap-3 max-[820px]:grid-cols-2">
            <StatTile
                v-for="tile in tiles"
                :key="tile.key"
                :href="tile.href"
                :label="t(`today.tiles.${tile.key}`)"
                :value="tile.value"
                :sub="t(`today.tileSubs.${tile.key}`)"
                :tone="tile.tone"
                :data-test="`tile-${tile.key}`"
            />
        </div>

        <div class="grid grid-cols-2 gap-3 max-[980px]:grid-cols-1">
            <!-- Needs you today -->
            <section
                class="rounded-2xl bg-surface px-4 py-3.5 shadow-card"
                data-test="needs-you"
            >
                <h2 class="mb-2 text-[15px] font-[650]">
                    {{ t('today.needsYou') }}
                </h2>
                <p
                    v-if="needsYou.length === 0"
                    class="text-[12.5px] text-ink-2"
                >
                    {{ t('today.allClear') }}
                </p>
                <button
                    v-for="car in needsYou"
                    :key="car.id"
                    type="button"
                    class="flex w-full items-start gap-2 border-t border-line py-2 text-left first:border-t-0"
                    @click="openCar(car.id)"
                >
                    <span class="font-mono font-semibold text-navy">{{
                        car.folderNo
                    }}</span>
                    <span class="min-w-0 flex-1 text-[12.5px]">
                        <span class="block"
                            >{{ t(`stages.${car.stage}`) }} ·
                            {{
                                [car.make, car.model].filter(Boolean).join(' ')
                            }}</span
                        >
                        <span class="block text-ink-2">
                            <Lock
                                v-if="car.blockers.length"
                                class="mr-1 inline size-3 text-warn"
                            />{{ nextActionText(car.next, t) }}
                        </span>
                    </span>
                    <Pill v-if="car.late" tone="bad">{{
                        t('board.lateDays', { days: car.days })
                    }}</Pill>
                </button>
            </section>

            <!-- Your Intercom / Waiting on others -->
            <section
                v-for="list in [
                    ['myIntercom', myTasks],
                    ['waitingOn', waiting],
                ] as const"
                :key="list[0]"
                class="rounded-2xl bg-surface px-4 py-3.5 shadow-card"
                :data-test="list[0]"
            >
                <h2 class="mb-2 text-[15px] font-[650]">
                    {{ t(`today.${list[0]}`) }}
                </h2>
                <p v-if="list[1].length === 0" class="text-[12.5px] text-ink-2">
                    {{ t('tasks.empty') }}
                </p>
                <Link
                    v-for="task in list[1]"
                    :key="task.id"
                    :href="intercom()"
                    class="flex items-center gap-2 border-t border-line py-2 text-[12.5px] first:border-t-0"
                >
                    <Pill tone="navy">{{ t(`tasks.types.${task.type}`) }}</Pill>
                    <span class="min-w-0 flex-1 truncate">{{
                        task.title
                    }}</span>
                    <span v-if="task.car" class="font-mono text-ink-3">{{
                        task.car.folderNo
                    }}</span>
                    <Pill
                        :tone="
                            daysUntil(task.dueOn, today) < 0
                                ? 'bad'
                                : daysUntil(task.dueOn, today) === 0
                                  ? 'warn'
                                  : 'neutral'
                        "
                        >{{ due(task) }}</Pill
                    >
                </Link>
            </section>

            <!-- Leaving port this week -->
            <section
                class="rounded-2xl bg-surface px-4 py-3.5 shadow-card"
                data-test="leaving"
            >
                <h2 class="mb-2 text-[15px] font-[650]">
                    {{ t('today.leaving') }}
                </h2>
                <p v-if="leaving.length === 0" class="text-[12.5px] text-ink-2">
                    {{ t('today.noneLeaving') }}
                </p>
                <button
                    v-for="car in leaving"
                    :key="car.id"
                    type="button"
                    class="flex w-full items-center gap-2 border-t border-line py-2 text-left text-[12.5px] first:border-t-0"
                    @click="openCar(car.id)"
                >
                    <span class="font-mono font-semibold text-navy">{{
                        car.folderNo
                    }}</span>
                    <span class="min-w-0 flex-1"
                        >{{ car.title }} · {{ car.vessel ?? '—'
                        }}<template v-if="car.port">
                            → {{ car.port }}</template
                        ></span
                    >
                    <Pill>{{ t('today.etd', { date: car.etd }) }}</Pill>
                </button>
            </section>
        </div>
    </div>
</template>
