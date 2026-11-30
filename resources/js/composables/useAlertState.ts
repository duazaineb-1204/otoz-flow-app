import { router, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import AlertController from '@/actions/App/Http/Controllers/AlertController';
import type { AlertState } from '@/lib/alerts';
import { ALERT_PROPS, markAllReadIn, markReadIn } from '@/lib/alerts';

const EMPTY: AlertState = { unread: 0, latest: [], critical: [] };

/**
 * The one shared alert state (`alertState` prop). The bell, the rail's
 * Alerts badge and Today's critical banner read it, so a change shows in
 * all of them at once. Marking read updates it straight away, then asks
 * the server and reloads only this prop.
 */
export function useAlertState() {
    const page = usePage();
    const state = computed(() => page.props.alertState ?? EMPTY);
    const visit = {
        preserveScroll: true,
        preserveState: true,
        only: ALERT_PROPS,
    };

    function markRead(id: string): void {
        if (page.props.alertState && !markReadIn(page.props.alertState, id)) {
            return;
        }

        router.post(AlertController.read.url({ alert: id }), {}, visit);
    }

    function markAllRead(): void {
        if (page.props.alertState) {
            markAllReadIn(page.props.alertState);
        }

        router.post(AlertController.readAll.url(), {}, visit);
    }

    return {
        unread: computed(() => state.value.unread),
        latest: computed(() => state.value.latest),
        critical: computed(() => state.value.critical),
        markRead,
        markAllRead,
    };
}
