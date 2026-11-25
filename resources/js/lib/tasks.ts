/**
 * Intercom tasks (design `intercom()` and the Daily brief). Pure, tested
 * in tests/js/tasksRegression.mjs.
 */
export type TaskAssigneeRow = {
    userId: number;
    name: string | null;
    status: 'pending' | 'received' | 'completed';
    note: string | null;
};

export type TaskRow = {
    id: number;
    number: string;
    title: string;
    type: string;
    description: string | null;
    requiredDocument: string | null;
    rule: 'any' | 'every';
    dueOn: string;
    status: 'open' | 'completed';
    createdAt: string;
    createdBy: { id: number; name: string } | null;
    car: { id: number; folderNo: string; title: string } | null;
    assignees: TaskAssigneeRow[];
};

export type TaskTab = 'todo' | 'mine' | 'all' | 'done';

const isMine = (task: TaskRow, me: number) =>
    task.assignees.some((a) => a.userId === me);

/** To-do (open, assigned to me), Assigned by me (open), All open, Completed. */
export function tasksFor(
    tasks: TaskRow[],
    tab: TaskTab,
    me: number,
): TaskRow[] {
    return tasks.filter((task) => {
        const open = task.status === 'open';

        return {
            todo: open && isMine(task, me),
            mine: open && task.createdBy?.id === me,
            all: open,
            done: !open,
        }[tab];
    });
}

/** Whole days from `today` to the due date (negative once overdue). */
export function daysUntil(dueOn: string, today: string): number {
    return Math.round(
        (Date.parse(`${dueOn}T00:00:00Z`) - Date.parse(`${today}T00:00:00Z`)) /
            86_400_000,
    );
}

/** My part of a task, if I am an assignee. */
export function myPart(task: TaskRow, me: number): TaskAssigneeRow | null {
    return task.assignees.find((a) => a.userId === me) ?? null;
}

/**
 * Daily brief: my tasks by urgency, and how many of all my tasks are done.
 */
export function dailyBrief(tasks: TaskRow[], me: number, today: string) {
    const mine = tasks.filter((task) => isMine(task, me));
    const open = mine.filter((task) => task.status === 'open');
    const days = (task: TaskRow) => daysUntil(task.dueOn, today);
    const done = mine.length - open.length;

    return {
        overdue: open.filter((task) => days(task) < 0),
        today: open.filter((task) => days(task) === 0),
        fresh: open.filter(
            (task) => days(task) > 0 && myPart(task, me)?.status === 'pending',
        ),
        upcoming: open.filter(
            (task) => days(task) > 0 && myPart(task, me)?.status !== 'pending',
        ),
        done,
        total: mine.length,
        percent: mine.length ? Math.round((100 * done) / mine.length) : 0,
    };
}
