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
    user: string | null;
    at: string;
};

export type ActivityFilter = 'all' | 'stages' | 'fields';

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
                e.type === 'inland',
        );
    }

    if (filter === 'fields') {
        return entries.filter((e) => e.type === 'field');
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
): string {
    const user = entry.user ?? t('activity.someone');

    if (entry.type === 'created') {
        return t('activity.created', { user });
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
