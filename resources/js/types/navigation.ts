import type { InertiaLinkProps } from '@inertiajs/vue3';
import type { LucideIcon } from 'lucide-vue-next';

export type NavItem = {
    title: string;
    href: NonNullable<InertiaLinkProps['href']>;
    icon?: LucideIcon;
    isActive?: boolean;
};

/**
 * An item in the left rail. `href` is null for a page that a later build
 * step adds: it shows, dimmed, so the rail already matches the design.
 */
export type RailItem = {
    key: string;
    labelKey: string;
    icon: LucideIcon;
    href: NonNullable<InertiaLinkProps['href']> | null;
    count?: number;
    hot?: boolean;
};

export type RailGroup = {
    labelKey: string;
    items: RailItem[];
};
