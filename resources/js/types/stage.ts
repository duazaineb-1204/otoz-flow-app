/**
 * A step a car goes through, as sent by the server (App\Support\StageCatalog,
 * shared prop `stages`). `position` (0–10) picks the colour: var(--st{n}).
 */
export type Stage = {
    key: string;
    number: number | null;
    position: number;
    label: string;
    plain: string;
    teams: ('JP' | 'PK')[];
    target: number;
    condition: string | null;
    alongside: boolean;
};
