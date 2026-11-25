import type { BoardInland } from '@/lib/inland';
import type { Stage } from '@/types/stage';

/**
 * Board logic that runs in the browser (design `boardCars()`): filters,
 * stage counts, which columns show, and the "Next:" line. Pure functions,
 * so tests/js/boardRegression.mjs checks them without a browser.
 */
export type NextAction = {
    type: 'blocker' | 'missing' | 'complete';
    key: string;
    more: number;
};

export type BoardCar = {
    id: number;
    folderNo: string;
    year: number | null;
    make: string | null;
    model: string | null;
    chassisNo: string;
    destination: string | null;
    country: string | null;
    dealer: string | null;
    stage: string;
    days: number;
    target: number;
    late: boolean;
    blockers: string[];
    progress: number;
    next: NextAction;
    owner: { id: number; name: string } | null;
    mine: boolean;
    /** Source, company and request status, for cars at Inland. */
    inland: BoardInland | null;
};

export type Office = 'all' | 'japan' | 'pakistan';

export type BoardFilters = {
    query: string;
    stage: string | null;
    lateOnly: boolean;
    blockedOnly: boolean;
    mine: boolean;
    office: Office;
};

export const NO_FILTERS: BoardFilters = {
    query: '',
    stage: null,
    lateOnly: false,
    blockedOnly: false,
    mine: false,
    office: 'all',
};

export function hasFilters(filters: BoardFilters): boolean {
    return (
        filters.query.trim() !== '' ||
        filters.stage !== null ||
        filters.lateOnly ||
        filters.blockedOnly ||
        filters.mine ||
        filters.office !== 'all'
    );
}

/** Cars matching every active filter. */
export function filterCars(
    cars: BoardCar[],
    filters: BoardFilters,
    stages: Stage[],
): BoardCar[] {
    const teams = new Map(stages.map((s) => [s.key, s.teams]));
    const query = filters.query.trim().toLowerCase();

    return cars.filter((car) => {
        if (filters.stage !== null && car.stage !== filters.stage) {
            return false;
        }

        if (filters.office !== 'all') {
            const team = filters.office === 'japan' ? 'JP' : 'PK';

            if (!(teams.get(car.stage) ?? []).includes(team)) {
                return false;
            }
        }

        if (filters.mine && !car.mine) {
            return false;
        }

        if (filters.lateOnly && !car.late) {
            return false;
        }

        if (filters.blockedOnly && car.blockers.length === 0) {
            return false;
        }

        if (query !== '') {
            const haystack = [
                car.folderNo,
                car.chassisNo,
                car.make,
                car.model,
                car.destination,
                car.country,
                car.dealer,
            ]
                .filter(Boolean)
                .join(' ')
                .toLowerCase();

            return haystack.includes(query);
        }

        return true;
    });
}

/** Cars and late cars per stage, for the stage strip. */
export function stageCounts(
    cars: BoardCar[],
): Record<string, { count: number; late: number }> {
    const counts: Record<string, { count: number; late: number }> = {};

    for (const car of cars) {
        counts[car.stage] ??= { count: 0, late: 0 };
        counts[car.stage].count++;

        if (car.late) {
            counts[car.stage].late++;
        }
    }

    return counts;
}

/**
 * Board columns: every stage, except conditional ones with no cars (unless
 * that stage is the one filtered on).
 */
export function visibleColumns(
    stages: Stage[],
    cars: BoardCar[],
    filters: BoardFilters,
): Stage[] {
    if (filters.stage !== null) {
        return stages.filter((s) => s.key === filters.stage);
    }

    return stages.filter(
        (s) => s.condition === null || cars.some((car) => car.stage === s.key),
    );
}

type Translate = (key: string, params?: Record<string, unknown>) => string;

/** The card's "Next:" text, translated. */
export function nextActionText(next: NextAction, t: Translate): string {
    if (next.type === 'blocker') {
        return t(`blockers.${next.key}`);
    }

    if (next.type === 'complete') {
        return t('board.complete', { stage: t(`stages.${next.key}`) });
    }

    const [scope, field] = next.key.split('.');
    const item =
        scope === 'doc' ? t(`docs.${field}`) : t(`req.${scope}.${field}`);

    return next.more > 0
        ? t('board.fillMore', { item, count: next.more })
        : t('board.fill', { item });
}
