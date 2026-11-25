/**
 * The Activity tab's text (design `activityTab()`): one line per entry,
 * built from the log (who, what, old and new value). Pure, tested in
 * tests/js/activityRegression.mjs.
 */
export type ActivityEntry = {
    id: number;
    type: 'created' | 'field' | 'stage' | string;
    stage: string | null;
    field: string | null;
    old: string | null;
    new: string | null;
    /** Free text, e.g. why a payment was set by hand. */
    message?: string | null;
    user: string | null;
    at: string;
};

export type ActivityFilter =
    'all' | 'stages' | 'fields' | 'documents' | 'comments';

type Translate = (key: string, params?: Record<string, unknown>) => string;
type Exists = (key: string) => boolean;

export function filterActivity(
    entries: ActivityEntry[],
    filter: ActivityFilter,
): ActivityEntry[] {
    if (filter === 'stages') {
        return entries.filter(
            (e) =>
                e.type === 'stage' ||
                e.type === 'created' ||
                e.type === 'inland' ||
                e.type === 'inspection' ||
                e.type === 'dispatch' ||
                e.type === 'lifecycle',
        );
    }

    if (filter === 'comments') {
        return entries.filter((e) => e.type === 'comment');
    }

    if (filter === 'documents') {
        return entries.filter(
            (e) => e.type === 'document' || e.type === 'dispatch',
        );
    }

    if (filter === 'fields') {
        return entries.filter(
            (e) =>
                e.type === 'field' ||
                e.type === 'payment' ||
                e.type === 'claim',
        );
    }

    return entries;
}

/** A stored value as people read it: choices translated, the rest as is. */
export function valueText(value: string, t: Translate, te: Exists): string {
    return te(`opt.${value}`) ? t(`opt.${value}`) : value;
}

/** The line shown for one entry. */
export function activityText(
    entry: ActivityEntry,
    t: Translate,
    te: Exists,
    money: (amount: string, currency: string) => string = (a, c) => `${a} ${c}`,
): string {
    const user = entry.user ?? t('activity.someone');

    if (entry.type === 'created') {
        return t('activity.created', { user });
    }

    if (entry.type === 'stage' && entry.field?.startsWith('reopen.')) {
        return t(`activity.${entry.field}`, {
            user,
            stage: t(`stages.${entry.stage}`),
            reason: entry.message ?? '',
        });
    }

    if (entry.type === 'stage') {
        const stage = t(`stages.${entry.stage}`);

        return entry.new
            ? t('activity.movedTo', {
                  user,
                  stage,
                  next: t(`stages.${entry.new}`),
              })
            : t('activity.completed', { user, stage });
    }

    // Inland request events (field: inland.request / reply / arrival / timeout).
    if (entry.type === 'inland') {
        const event = (entry.field ?? '').replace('inland.', '');
        const key =
            event === 'request' && entry.old !== null ? 'requestOther' : event;

        return t(`activity.inland.${key}`, {
            user,
            company: entry.new,
            old: entry.old,
            yard: entry.new,
        });
    }

    // Docs Dispatch: papers sent (value: method) or their receipt (value: status).
    if (entry.type === 'dispatch') {
        const documents = (entry.message ?? '')
            .split(', ')
            .filter(Boolean)
            .map((doc) => t(`dispatch.documents.${doc}`))
            .join(t('dispatch.separator'));

        return t(
            entry.field === 'dispatch.sent'
                ? 'activity.dispatch.sent'
                : `activity.dispatch.${entry.new}`,
            {
                user,
                documents,
                method: t(`dispatch.methods.${entry.new}`),
            },
        );
    }

    // Cancelled (reason, note), released, or the lifecycle status changing.
    if (entry.type === 'lifecycle') {
        if (entry.field === 'lifecycle.cancelled') {
            return t('activity.lifecycle.cancelled', {
                user,
                reason: t(`closing.reasons.${entry.new}`),
                note: entry.message ? ` · ${entry.message}` : '',
            });
        }

        if (entry.field === 'lifecycle.released') {
            return t('activity.lifecycle.released', { user });
        }

        return t('activity.lifecycle.status', {
            status: t(`drawer.lifecycle.${entry.new}`),
        });
    }

    // Chat: a comment or reply, with its start.
    if (entry.type === 'comment') {
        return t(
            entry.field === 'comment.replied'
                ? 'activity.comment.replied'
                : 'activity.comment.posted',
            { user, text: entry.message ?? '' },
        );
    }

    // Documents: uploaded / replaced / deleted, with the file names.
    if (entry.type === 'document') {
        return t(
            `activity.document.${(entry.field ?? '').replace('document.', '')}`,
            {
                user,
                type: t(`docs.${entry.new}`),
                files: entry.message ?? '',
            },
        );
    }

    // An internal claim's status.
    if (entry.type === 'claim') {
        const claim = t(
            `closing.claim.${(entry.field ?? '').replace('claim.', '')}`,
        );

        return entry.new === null
            ? t('activity.claimCleared', { user, claim })
            : t('activity.claim', {
                  user,
                  claim,
                  status: t(`closing.status.${entry.new}`),
              });
    }

    // Payment set by hand, with the reason.
    if (entry.type === 'payment') {
        return t('activity.payment', {
            user,
            value: valueText(entry.new ?? '', t, te),
            reason: entry.message ?? '',
        });
    }

    // Inspection failure events (field: inspection.decision / repaired / …).
    if (entry.type === 'inspection') {
        const event = (entry.field ?? '').replace('inspection.', '');
        const key = {
            decision: `decision_${entry.new}`,
            repaired: `repaired_${entry.new}`,
            reinspection: `reinspection_${entry.new}`,
            sold: entry.new === null ? 'sold' : 'soldProfitLoss',
        }[event];

        // The sale's profit / loss is stored as "<amount> <currency>".
        const [amount, currency] = (entry.new ?? '').split(' ');
        const value =
            event === 'sold' && currency ? money(amount, currency) : entry.new;

        return t(`activity.inspection.${key ?? event}`, { user, value });
    }

    const field = t(`req.${entry.field}`);

    if (entry.new === null) {
        return t('activity.cleared', { user, field });
    }

    const value = valueText(entry.new, t, te);

    return entry.old === null
        ? t('activity.set', { user, field, value })
        : t('activity.changed', {
              user,
              field,
              old: valueText(entry.old, t, te),
              value,
          });
}
