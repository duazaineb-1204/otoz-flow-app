import {
    Bell,
    Car,
    ChartColumn,
    CircleHelp,
    Flag,
    House,
    JapaneseYen,
    LayoutGrid,
    MessagesSquare,
    ScanLine,
    Settings,
    Ship,
    Sparkles,
    Users,
} from 'lucide-vue-next';
import {
    alerts,
    analytics,
    copilot,
    board,
    dashboard,
    help,
    intercom,
    outcomes,
    scan,
    shipments,
    team,
} from '@/routes';
import { index as carsIndex } from '@/routes/cars';
import { chase as financeChase } from '@/routes/finance';
import { edit as editProfile } from '@/routes/profile';
import type { RailGroup } from '@/types';

/**
 * The left rail, in the design's order. Pages a later build step adds have
 * `href: null`; they show dimmed until then (see PLAN.md, section 6).
 */
export function useRailNav(): RailGroup[] {
    return [
        {
            labelKey: 'nav.work',
            items: [
                {
                    key: 'today',
                    labelKey: 'nav.today',
                    icon: House,
                    href: dashboard(),
                },
                {
                    key: 'board',
                    labelKey: 'nav.board',
                    icon: LayoutGrid,
                    href: board(),
                },
                {
                    key: 'cars',
                    labelKey: 'nav.cars',
                    icon: Car,
                    href: carsIndex(),
                },
                {
                    key: 'scan',
                    labelKey: 'nav.scan',
                    icon: ScanLine,
                    href: scan(),
                },
                {
                    key: 'intercom',
                    labelKey: 'nav.intercom',
                    icon: MessagesSquare,
                    href: intercom(),
                },
                {
                    key: 'finance',
                    labelKey: 'nav.finance',
                    icon: JapaneseYen,
                    href: financeChase(),
                },
                {
                    key: 'shipments',
                    labelKey: 'nav.shipments',
                    icon: Ship,
                    href: shipments(),
                },
                {
                    key: 'outcomes',
                    labelKey: 'nav.outcomes',
                    icon: Flag,
                    href: outcomes(),
                },
            ],
        },
        {
            labelKey: 'nav.insight',
            items: [
                {
                    key: 'alerts',
                    labelKey: 'nav.alerts',
                    icon: Bell,
                    href: alerts(),
                },
                {
                    key: 'analytics',
                    labelKey: 'nav.analytics',
                    icon: ChartColumn,
                    href: analytics(),
                },
                {
                    key: 'copilot',
                    labelKey: 'nav.copilot',
                    icon: Sparkles,
                    href: copilot(),
                },
                {
                    key: 'team',
                    labelKey: 'nav.team',
                    icon: Users,
                    href: team(),
                },
            ],
        },
        {
            labelKey: 'nav.support',
            items: [
                {
                    key: 'help',
                    labelKey: 'nav.help',
                    icon: CircleHelp,
                    href: help(),
                },
                {
                    key: 'account',
                    labelKey: 'nav.account',
                    icon: Settings,
                    href: editProfile(),
                },
            ],
        },
    ];
}
