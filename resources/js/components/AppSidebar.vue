<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import {
    ArrowLeftRight,
    ChevronRight,
    Globe,
    X,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import AppLogo from '@/components/AppLogo.vue';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import UserMenuContent from '@/components/UserMenuContent.vue';
import { useCurrentUrl } from '@/composables/useCurrentUrl';
import { getInitials } from '@/composables/useInitials';
import { useSidebar } from '@/composables/useSidebar';
import { navIcon } from '@/lib/navIcons';
import type { NavSection } from '@/types';

const { isCurrentUrl, isCurrentOrParentUrl } = useCurrentUrl();
const { sidebarOpen, mobileSidebarOpen, closeMobileSidebar } = useSidebar();
const page = usePage();
const auth = computed(() => page.props.auth);

/**
 * The menu is built per role on the server (NavigationBuilder), already
 * filtered by permission, entitlement and branch.
 */
const navigation = computed(() => page.props.navigation ?? null);
const sections = computed<NavSection[]>(() => navigation.value?.sections ?? []);
const dashboardHref = computed(
    () => navigation.value?.dashboard?.href ?? '/dashboard',
);
const isPlatformMode = computed(() => navigation.value?.mode === 'platform');
const canExitToPlatform = computed(
    () => navigation.value?.is_platform_owner === true && !isPlatformMode.value,
);
const canEnterProperty = computed(
    () => isPlatformMode.value && page.props.branch?.current != null,
);

function testIdSlug(title: string): string {
    return title.toLowerCase().replace(/[^a-z0-9]+/g, '-');
}

const openGroups = ref<Set<string>>(new Set());

function isGroupActive(section: NavSection): boolean {
    return section.items.some((item) => isCurrentOrParentUrl(item.href));
}

function isGroupOpen(section: NavSection): boolean {
    return openGroups.value.has(section.title) || isGroupActive(section);
}

function toggleGroup(section: NavSection) {
    if (openGroups.value.has(section.title)) {
        openGroups.value.delete(section.title);
    } else {
        openGroups.value.add(section.title);
    }
}

function groupButtonClasses(section: NavSection): string {
    const base =
        'group flex w-full items-center rounded-lg p-2 text-sm font-medium text-sidebar-foreground hover:bg-sidebar-accent transition-colors';
    return isGroupActive(section)
        ? `${base} bg-sidebar-accent text-sidebar-accent-foreground`
        : base;
}

function childLinkClasses(href: string): string {
    const base =
        'group flex items-center rounded-lg py-1.5 pl-9 pr-2 text-sm font-medium text-sidebar-foreground/80 hover:bg-sidebar-accent transition-colors';
    return isCurrentUrl(href)
        ? `${base} bg-sidebar-accent text-sidebar-accent-foreground`
        : base;
}

const modeSwitchClasses =
    'group flex w-full items-center rounded-lg p-2 text-sm font-medium text-sidebar-foreground/80 hover:bg-sidebar-accent transition-colors';
</script>

<template>
    <aside
        class="border-sidebar-border bg-sidebar fixed inset-y-0 left-0 z-40 w-64 shrink-0 -translate-x-full border-r transition-transform duration-200 ease-in-out lg:static lg:h-screen lg:translate-x-0"
        :class="{
            'translate-x-0': mobileSidebarOpen,
            'lg:w-64': sidebarOpen,
            'lg:w-16': !sidebarOpen,
        }"
        aria-label="Sidebar"
    >
        <div class="flex h-full flex-col overflow-y-auto px-3 py-4">
            <div class="mb-4 flex items-center justify-between px-1">
                <Link
                    :href="dashboardHref"
                    data-testid="nav-link-home"
                    class="flex min-w-0 items-center gap-2"
                    :class="{ 'lg:justify-center': !sidebarOpen }"
                >
                    <AppLogo />
                </Link>
                <button
                    type="button"
                    class="text-muted-foreground hover:bg-sidebar-accent rounded-lg p-1.5 lg:hidden"
                    aria-label="Close menu"
                    @click="closeMobileSidebar"
                >
                    <X class="h-5 w-5" />
                </button>
            </div>

            <p
                v-if="isPlatformMode"
                data-testid="nav-platform-console-label"
                class="text-sidebar-foreground/60 mb-2 px-2 text-xs font-semibold tracking-wide uppercase"
                :class="{ 'lg:hidden': !sidebarOpen }"
            >
                Platform console
            </p>

            <nav class="flex-1 space-y-1" aria-label="Platform">
                <Collapsible
                    v-for="section in sections"
                    :key="section.title"
                    :open="isGroupOpen(section)"
                >
                    <CollapsibleTrigger as-child>
                        <button
                            type="button"
                            :data-testid="`nav-group-${testIdSlug(section.title)}`"
                            :class="groupButtonClasses(section)"
                            :title="section.title"
                            @click="toggleGroup(section)"
                        >
                            <component
                                :is="navIcon(section.icon)"
                                class="text-sidebar-foreground/60 group-hover:text-sidebar-foreground h-5 w-5 shrink-0 transition-colors"
                            />
                            <span
                                class="ms-3 flex-1 text-left whitespace-nowrap"
                                :class="{ 'lg:hidden': !sidebarOpen }"
                                >{{ section.title }}</span
                            >
                            <ChevronRight
                                class="text-sidebar-foreground/40 h-4 w-4 shrink-0 transition-transform duration-200"
                                :class="{
                                    'rotate-90': isGroupOpen(section),
                                    'lg:hidden': !sidebarOpen,
                                }"
                            />
                        </button>
                    </CollapsibleTrigger>
                    <CollapsibleContent>
                        <Link
                            v-for="item in section.items"
                            :key="item.key"
                            :href="item.href"
                            :data-testid="`nav-link-${testIdSlug(item.title)}`"
                            :class="childLinkClasses(item.href)"
                            :title="item.title"
                            @click="closeMobileSidebar"
                        >
                            <component
                                :is="navIcon(item.icon)"
                                class="text-sidebar-foreground/60 group-hover:text-sidebar-foreground h-4 w-4 shrink-0 transition-colors"
                            />
                            <span
                                class="ms-3 flex-1 whitespace-nowrap"
                                :class="{ 'lg:hidden': !sidebarOpen }"
                                >{{ item.title }}</span
                            >
                        </Link>
                    </CollapsibleContent>
                </Collapsible>

                <Link
                    v-if="canExitToPlatform"
                    href="/platform/console/enter"
                    method="post"
                    as="button"
                    data-testid="nav-enter-platform-console"
                    :class="modeSwitchClasses"
                    title="Platform console"
                    @click="closeMobileSidebar"
                >
                    <Globe
                        class="text-sidebar-foreground/60 group-hover:text-sidebar-foreground h-5 w-5 shrink-0 transition-colors"
                    />
                    <span
                        class="ms-3 flex-1 text-left whitespace-nowrap"
                        :class="{ 'lg:hidden': !sidebarOpen }"
                        >Platform console</span
                    >
                </Link>
                <Link
                    v-if="canEnterProperty"
                    href="/platform/console/exit"
                    method="post"
                    as="button"
                    data-testid="nav-exit-platform-console"
                    :class="modeSwitchClasses"
                    :title="`Open ${page.props.branch?.current?.name ?? 'property'}`"
                    @click="closeMobileSidebar"
                >
                    <ArrowLeftRight
                        class="text-sidebar-foreground/60 group-hover:text-sidebar-foreground h-5 w-5 shrink-0 transition-colors"
                    />
                    <span
                        class="ms-3 flex-1 truncate text-left whitespace-nowrap"
                        :class="{ 'lg:hidden': !sidebarOpen }"
                        >Open {{ page.props.branch?.current?.name }}</span
                    >
                </Link>
            </nav>

            <div class="border-sidebar-border mt-4 border-t pt-4">
                <DropdownMenu>
                    <DropdownMenuTrigger as-child>
                        <button
                            type="button"
                            class="hover:bg-sidebar-accent flex w-full items-center gap-2 rounded-lg p-2 text-left focus:outline-none"
                            :aria-label="`Account: ${auth.user?.name}`"
                            aria-haspopup="menu"
                        >
                            <Avatar class="size-8 shrink-0">
                                <AvatarImage
                                    v-if="auth.user?.avatar"
                                    :src="auth.user.avatar"
                                    :alt="auth.user?.name ?? 'User'"
                                />
                                <AvatarFallback class="text-xs font-medium">
                                    {{ getInitials(auth.user?.name) }}
                                </AvatarFallback>
                            </Avatar>
                            <span
                                class="min-w-0 flex-1"
                                :class="{ 'lg:hidden': !sidebarOpen }"
                            >
                                <span
                                    class="text-sidebar-foreground block truncate text-sm font-medium"
                                >
                                    {{ auth.user?.name }}
                                </span>
                                <span
                                    class="text-sidebar-foreground/60 block truncate text-xs"
                                >
                                    {{ auth.user?.email }}
                                </span>
                            </span>
                        </button>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent side="top" class="w-56">
                        <UserMenuContent :user="auth.user" />
                    </DropdownMenuContent>
                </DropdownMenu>
            </div>
        </div>
    </aside>

    <div
        v-if="mobileSidebarOpen"
        class="fixed inset-0 z-30 bg-black/50 lg:hidden"
        aria-hidden="true"
        @click="closeMobileSidebar"
    />
</template>
