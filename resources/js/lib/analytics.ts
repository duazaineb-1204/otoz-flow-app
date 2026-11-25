/**
 * Analytics figures (PLAN.md 2.2), worked out in the browser from the
 * active cars. Pure, tested in tests/js/analyticsRegression.mjs.
 */
export type AnalyticsCar = {
    id: number;
    folderNo: string;
    make: string | null;
    model: string | null;
    dealer: string | null;
    country: string | null;
    stage: string;
    days: number;
    target: number;
    late: boolean;
    purchased: string | null;
    sale: { amount: number; currency: string } | null;
    paidPercent: number;
    fullyPaid: boolean;
};

export type AnalyticsFilters = {
    dealer: string;
    country: string;
    stage: string;
    make: string;
};

export function filterCars(
    cars: AnalyticsCar[],
    f: AnalyticsFilters,
): AnalyticsCar[] {
    return cars.filter(
        (car) =>
            (!f.dealer || car.dealer === f.dealer) &&
            (!f.country || car.country === f.country) &&
            (!f.stage || car.stage === f.stage) &&
            (!f.make || car.make === f.make),
    );
}

/** The choices each filter offers (sorted, no blanks). */
export function options(
    cars: AnalyticsCar[],
    key: 'dealer' | 'country' | 'make',
): string[] {
    return [
        ...new Set(cars.map((car) => car[key]).filter((v): v is string => !!v)),
    ].sort();
}

export function tiles(cars: AnalyticsCar[]) {
    const late = cars.filter((car) => car.late).length;

    return {
        cars: cars.length,
        latePercent: cars.length ? Math.round((100 * late) / cars.length) : 0,
        avgDays: cars.length
            ? Math.round(
                  (10 * cars.reduce((s, c) => s + c.days, 0)) / cars.length,
              ) / 10
            : 0,
        fullyPaid: cars.filter((car) => car.fullyPaid).length,
    };
}

/** Per stage: how many cars, and their average days against the target. */
export function perStage(
    cars: AnalyticsCar[],
    stages: { key: string; target: number }[],
) {
    return stages.map((stage) => {
        const here = cars.filter((car) => car.stage === stage.key);

        return {
            key: stage.key,
            target: stage.target,
            count: here.length,
            avgDays: here.length
                ? Math.round(
                      (10 * here.reduce((s, c) => s + c.days, 0)) / here.length,
                  ) / 10
                : 0,
        };
    });
}

/** Oldest purchases first (vehicle aging). */
export function aging(cars: AnalyticsCar[], today: string, limit = 10) {
    return cars
        .filter((car) => car.purchased)
        .map((car) => ({
            ...car,
            age: Math.round(
                (Date.parse(`${today}T00:00:00Z`) -
                    Date.parse(`${car.purchased}T00:00:00Z`)) /
                    86_400_000,
            ),
        }))
        .sort((a, b) => b.age - a.age)
        .slice(0, limit);
}

/** Sums per currency (never converted). */
function perCurrency(
    entries: { amount: number; currency: string }[],
): Record<string, number> {
    return entries.reduce<Record<string, number>>(
        (sum, e) => ({
            ...sum,
            [e.currency]: (sum[e.currency] ?? 0) + e.amount,
        }),
        {},
    );
}

/** Sale prices of fully-paid cars, per currency. */
export function fullyPaidSales(cars: AnalyticsCar[]): Record<string, number> {
    return perCurrency(
        cars.filter((c) => c.fullyPaid && c.sale).map((c) => c.sale!),
    );
}

/** "Money left on the table": the unpaid part of each known sale price, per currency. */
export function stillToCollect(cars: AnalyticsCar[]): Record<string, number> {
    return perCurrency(
        cars
            .filter((c) => !c.fullyPaid && c.sale)
            .map((c) => ({
                amount:
                    Math.round(c.sale!.amount * (100 - c.paidPercent)) / 100,
                currency: c.sale!.currency,
            })),
    );
}
