import type { InertiaLinkProps } from '@inertiajs/vue3';
import type { LucideIcon } from '@lucide/vue';

export type BreadcrumbItem = {
    title: string;
    href: NonNullable<InertiaLinkProps['href']>;
};

export type NavItem = {
    title: string;
    href: NonNullable<InertiaLinkProps['href']>;
    icon?: LucideIcon;
    isActive?: boolean;
    permission?: string;
    entitlement?: string;
    platformOnly?: boolean;
    requiresBranch?: boolean;
    children?: NavItem[];
};

export type NavLink = {
    key: string;
    title: string;
    href: string;
    icon: string;
};

export type NavSection = {
    title: string;
    icon: string;
    items: NavLink[];
};

export type Navigation = {
    mode: 'platform' | 'hotel';
    is_platform_owner: boolean;
    home: { title: string; href: string };
    dashboard: { title: string; href: string };
    sections: NavSection[];
};
