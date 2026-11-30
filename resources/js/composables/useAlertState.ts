import { router, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import AlertController from '@/actions/App/Http/Controllers/AlertController';
import type { AlertState } from '@/lib/alerts';
import { ALERT_PROPS, markAllReadIn, markReadIn } from '@/lib/alerts';

const EMPTY: AlertState = { unread: 0, latest: [], critical: [] };

type ReadOptions = {
    /** Extra page props to reload with the alert state (e.g. the Alerts list). */
    also?: string[];
    /** Runs once the server has saved the change. */
    then?: () => void;
};

/**
 * The one shared alert state (`alertState` prop). The bell, the rail's
 * Alerts badge, the Alerts page's Unread tab and Today's critical banner
 * read it, so a change shows in all of them at once. Marking read updates
 * it straight away, then asks the server and reloads only these props.
 */
export function useAlertState() {
    const page = usePage();
    const state = computed(() => page.props.alertState ?? EMPTY);

    function post(url: string, options: ReadOptions): void {
        router.post(
            url,
            {},
            {
                preserveScroll: true,
                preserveState: true,
                only: [...ALERT_PROPS, ...(options.also ?? [])],
                // Any navigation (e.g. opening the car) waits for this, so
                // it is never cancelled before it reaches the server.
                onFinish: () => options.then?.(),
            },
        );
    }

    function markRead(id: string, options: ReadOptions = {}): void {
        if (page.props.alertState && !markReadIn(page.props.alertState, id)) {
            options.then?.();

            return;
        }

        post(AlertController.read.url({ alert: id }), options);
    }

    function markAllRead(options: ReadOptions = {}): void {
        if (page.props.alertState) {
            markAllReadIn(page.props.alertState);
        }

        post(AlertController.readAll.url(), options);
    }

    return {
        unread: computed(() => state.value.unread),
        latest: computed(() => state.value.latest),
        critical: computed(() => state.value.critical),
        markRead,
        markAllRead,
    };
}
