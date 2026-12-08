<?php

namespace App\Services\Navigation;

use App\Models\Branch;
use App\Models\User;
use App\Services\EntitlementService;

/**
 * Builds the sidebar for a user: the platform console for platform owners
 * outside a property, otherwise the merged workspaces of the user's roles.
 * Every item passes through the real Gate, so Gate::before applies.
 */
class NavigationBuilder
{
    public const PLATFORM_CONSOLE_SESSION_KEY = 'nav.platform_console';

    public function __construct(
        private NavCatalog $catalog,
        private RoleWorkspaces $workspaces,
        private EntitlementService $entitlementService,
    ) {}

    /**
     * @param  array<string, bool|int>|null  $entitlements  Null means the tenant is unmetered.
     * @return array{
     *     mode: 'platform'|'hotel',
     *     is_platform_owner: bool,
     *     home: array{title: string, href: string},
     *     dashboard: array{title: string, href: string},
     *     sections: array<int, array{title: string, icon: string, items: array<int, array{key: string, title: string, href: string, icon: string}>}>
     * }
     */
    public function build(User $user, ?Branch $branch, ?array $entitlements, bool $platformConsoleRequested = false): array
    {
        $isPlatformMode = $this->isPlatformMode($user, $branch, $platformConsoleRequested);

        $workspaces = $isPlatformMode
            ? [$this->workspaces->platformConsole()]
            : $this->workspacesFor($user);

        $isVisible = fn (NavItem $item): bool => $this->isVisible($item, $user, $branch, $entitlements);

        return [
            'mode' => $isPlatformMode ? 'platform' : 'hotel',
            'is_platform_owner' => $user->is_global_admin === true,
            'home' => [
                'title' => 'Home',
                'href' => $this->homeHref($workspaces, $branch, $isVisible),
            ],
            'dashboard' => [
                'title' => 'Dashboard',
                'href' => $isPlatformMode
                    ? $this->catalog->get('platform_dashboard')->path
                    : $this->catalog->get('dashboard')->path,
            ],
            'sections' => $this->sections($workspaces, $branch, $isVisible),
        ];
    }

    /**
     * Where the user should land after logging in.
     */
    public function homeFor(User $user): string
    {
        $branch = $user->currentBranch;

        return $this->build($user, $branch, $this->entitlementsFor($branch))['home']['href'];
    }

    /**
     * @return array<string, bool|int>|null
     */
    public function entitlementsFor(?Branch $branch): ?array
    {
        if (! $branch instanceof Branch) {
            return null;
        }

        return $this->entitlementService->resolveForBranch($branch)
            ?? (config('entitlements.enforce_without_subscription') ? [] : null);
    }

    private function isPlatformMode(User $user, ?Branch $branch, bool $platformConsoleRequested): bool
    {
        $hasPlatformAccess = $user->is_global_admin === true || (
            ! $branch instanceof Branch && $user->hasAnyPermission([
                'platform.access.view',
                'platform.catalog.view',
                'platform.tenants.view',
                'platform.billing.manage',
                'platform.reports.view',
                'platform.integrations.view',
                'platform.security.view',
            ])
        );

        return $hasPlatformAccess && (! $branch instanceof Branch || $platformConsoleRequested);
    }

    /**
     * Curated workspaces of the user's roles in priority order, plus the
     * module fallback when any role (or none at all) has no workspace.
     *
     * @return array<int, array{home: string|null, sections: array<int, array{title: string, icon: string, items: array<int, string>}>}>
     */
    private function workspacesFor(User $user): array
    {
        $roles = $user->getRoleNames()
            ->sortBy(fn (string $role): int => ($index = array_search($role, RoleWorkspaces::PRIORITY, true)) === false ? PHP_INT_MAX : $index)
            ->values();

        $workspaces = $roles
            ->map(fn (string $role): ?array => $this->workspaces->for($role))
            ->filter()
            ->values()
            ->all();

        $hasUncuratedRole = $roles->isEmpty()
            || $roles->contains(fn (string $role): bool => $this->workspaces->for($role) === null);

        if ($hasUncuratedRole) {
            $workspaces[] = ['home' => null, 'sections' => $this->catalog->modules()];
        }

        return $workspaces;
    }

    /**
     * @param  array<int, array{home: string|null, sections: array<int, array{title: string, icon: string, items: array<int, string>}>}>  $workspaces
     * @param  callable(NavItem): bool  $isVisible
     * @return array<int, array{title: string, icon: string, items: array<int, array{key: string, title: string, href: string, icon: string}>}>
     */
    private function sections(array $workspaces, ?Branch $branch, callable $isVisible): array
    {
        $sections = [];
        $seenKeys = [];

        foreach ($workspaces as $workspace) {
            foreach ($workspace['sections'] as $section) {
                foreach ($section['items'] as $key) {
                    $item = $this->catalog->get($key);

                    if (isset($seenKeys[$key]) || ! $isVisible($item)) {
                        continue;
                    }

                    $seenKeys[$key] = true;
                    $sections[$section['title']] ??= [
                        'title' => $section['title'],
                        'icon' => $section['icon'],
                        'items' => [],
                    ];
                    $sections[$section['title']]['items'][] = [
                        'key' => $item->key,
                        'title' => $item->title,
                        'href' => $this->href($item, $branch),
                        'icon' => $item->icon,
                    ];
                }
            }
        }

        return array_values($sections);
    }

    /**
     * @param  array<int, array{home: string|null, sections: array<int, array{title: string, icon: string, items: array<int, string>}>}>  $workspaces
     * @param  callable(NavItem): bool  $isVisible
     */
    private function homeHref(array $workspaces, ?Branch $branch, callable $isVisible): string
    {
        foreach ($workspaces as $workspace) {
            if ($workspace['home'] !== null) {
                $item = $this->catalog->get($workspace['home']);

                if ($isVisible($item)) {
                    return $this->href($item, $branch);
                }
            }

            foreach ($workspace['sections'] as $section) {
                foreach ($section['items'] as $key) {
                    $item = $this->catalog->get($key);

                    if ($isVisible($item)) {
                        return $this->href($item, $branch);
                    }
                }
            }
        }

        return $this->catalog->get('dashboard')->path;
    }

    /**
     * @param  array<string, bool|int>|null  $entitlements
     */
    private function isVisible(NavItem $item, User $user, ?Branch $branch, ?array $entitlements): bool
    {
        if ($item->platformOnly) {
            if ($item->key === 'subscriptions' && $user->is_global_admin !== true) {
                return false;
            }

            if ($user->is_global_admin !== true && ! $user->hasAnyPermission([
                'platform.access.view',
                'platform.catalog.view',
                'platform.tenants.view',
                'platform.billing.manage',
                'platform.reports.view',
                'platform.integrations.view',
                'platform.security.view',
            ])) {
                return false;
            }
        }

        if ($item->requiresBranch && ! $branch instanceof Branch) {
            return false;
        }

        if ($item->entitlement !== null && $entitlements !== null && ($entitlements[$item->entitlement] ?? false) !== true) {
            return false;
        }

        return $item->permission === null || $user->can($item->permission);
    }

    private function href(NavItem $item, ?Branch $branch): string
    {
        return $item->requiresBranch && $branch instanceof Branch
            ? "/branches/{$branch->id}{$item->path}"
            : $item->path;
    }
}
