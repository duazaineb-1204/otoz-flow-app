/**
 * Car chat (design `chatTab()`). Pure, tested in tests/js/chatRegression.mjs.
 */
export type ChatLine = {
    id: number;
    userId: number | null;
    user: string | null;
    body: string;
    at: string;
};

export type ChatThread = ChatLine & { replies: ChatLine[] };

export type ChatData = { threads: ChatThread[]; people: string[] };

/** The design's quick-question chips (keys under chat.quick). */
export const QUICK_QUESTIONS = [
    'ad',
    'plate',
    'ec',
    'ecDate',
    'callAuction',
    'inlandUnit',
    'invoice',
    'payment',
] as const;

/**
 * A comment split into text and @mentions of known people (full name or
 * first name, any case), for highlighting.
 */
export function mentionParts(
    body: string,
    people: string[],
): { text: string; mention: boolean }[] {
    const names = people
        .flatMap((name) => [name, name.split(' ')[0]])
        .filter(Boolean)
        .sort((a, b) => b.length - a.length)
        .map((name) => name.replace(/[.*+?^${}()|[\]\\]/g, '\\$&'));

    if (names.length === 0 || !body.includes('@')) {
        return [{ text: body, mention: false }];
    }

    const pattern = new RegExp(`(@(?:${names.join('|')}))(?![\\p{L}])`, 'giu');

    // With a capture group, split puts the mentions at the odd positions.
    return body
        .split(pattern)
        .map((text, index) => ({ text, mention: index % 2 === 1 }))
        .filter((part) => part.text !== '');
}
