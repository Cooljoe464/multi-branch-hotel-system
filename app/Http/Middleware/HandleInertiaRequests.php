<?php

namespace App\Http\Middleware;

use App\Models\Branch;
use App\Models\Branding;
use App\Services\Navigation\NavigationBuilder;
use App\Support\DevBypass;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function __construct(private NavigationBuilder $navigation) {}

    public function share(Request $request): array
    {
        $branchContext = $this->resolveBranchData($request);

        return [
            ...parent::share($request),
            'name' => $this->resolveAppName(),
            'branding' => $this->resolveBrandingData($request),
            'auth' => [
                'user' => $request->user(),
                'roles' => $request->user()?->getRoleNames()->values()->all() ?? [],
                'permissions' => $request->user()?->getAllPermissions()->pluck('name')->values()->all() ?? [],
                'mfa_confirmed' => $request->user() !== null && (
                    $request->user()->hasEnabledTwoFactorAuthentication()
                    || $request->user()->hasPasskeysEnabled()
                    || DevBypass::allows($request->user())
                ),
            ],
            'devBypassEnabled' => app()->environment('local') && config()->boolean('auth.dev_bypass.enabled', false),
            // Many page controllers also publish a `branch` prop (usually a
            // Branch model or a narrow subset), which shadows the shared
            // prop. `branchContext` is a dedicated key the shell can always
            // rely on for the switcher.
            'branch' => $branchContext,
            'branchContext' => $branchContext,
            'entitlements' => $this->resolveEntitlements($request),
            'navigation' => fn (): ?array => $this->resolveNavigation($request),
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }

    private function resolveAppName(): string
    {
        try {
            $branding = Branding::instance();
            $appName = $branding->app_name;
        } catch (\Throwable) {
            $appName = config('app.name');
        }

        return is_string($appName) ? $appName : 'Laravel';
    }

    /**
     * @return array<string, mixed>
     */
    private function resolveBrandingData(Request $request): array
    {
        try {
            $branding = Branding::instance();
            $branch = $this->resolveCurrentBranch($request);
            $branchTheme = is_array($branch?->theme) ? $branch->theme : [];

            return [
                'app_name' => $branding->app_name,
                'logo_url' => $branchTheme['logo_url'] ?? $branding->logo_url,
                'primary_color' => $branchTheme['primary_color'] ?? $branding->primary_color,
                'secondary_color' => $branchTheme['secondary_color'] ?? $branding->secondary_color,
                'accent_color' => $branchTheme['accent_color'] ?? $branding->accent_color,
                'welcome_message' => $branchTheme['welcome_message'] ?? $branding->welcome_message,
                'footer_text' => $branding->footer_text,
                'custom_css' => $branding->custom_css,
                'enabled_modules' => $branding->enabled_modules ?? Branding::AVAILABLE_MODULES,
                'branch_theme' => $branchTheme,
            ];
        } catch (\Throwable) {
            return [
                'app_name' => config('app.name', 'Laravel'),
                'logo_url' => null,
                'primary_color' => null,
                'secondary_color' => null,
                'accent_color' => null,
                'welcome_message' => null,
                'footer_text' => null,
                'custom_css' => null,
                'enabled_modules' => Branding::AVAILABLE_MODULES,
                'branch_theme' => [],
            ];
        }
    }

    /**
     * What the current tenant may use, for hiding navigation only: the
     * backend middleware stays the authority. Null means unmetered.
     *
     * @return array<string, bool|int>|null
     */
    private function resolveEntitlements(Request $request): ?array
    {
        return $this->navigation->entitlementsFor($this->resolveCurrentBranch($request));
    }

    /**
     * The role-specific sidebar, built and permission-checked on the server.
     *
     * @return array<string, mixed>|null
     */
    private function resolveNavigation(Request $request): ?array
    {
        $user = $request->user();

        if (! $user) {
            return null;
        }

        $branch = $this->resolveCurrentBranch($request);

        return $this->navigation->build(
            $user,
            $branch,
            $this->navigation->entitlementsFor($branch),
            (bool) $request->session()->get(NavigationBuilder::PLATFORM_CONSOLE_SESSION_KEY, false),
        );
    }

    private function resolveCurrentBranch(Request $request): ?Branch
    {
        $branch = $request->get('_branch');

        if (! $branch instanceof Branch) {
            $branch = $request->user()?->currentBranch;
        }

        return $branch instanceof Branch ? $branch : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function resolveBranchData(Request $request): ?array
    {
        $user = $request->user();

        if (! $user) {
            return null;
        }

        $currentBranch = $request->get('_branch');

        if (! $currentBranch instanceof Branch) {
            $currentBranch = $user->currentBranch;
        }

        if (! $currentBranch instanceof Branch) {
            return null;
        }

        $branding = Branding::instance();

        $currencyCode = $currentBranch->currency_code ?: $branding->currency_code;
        $currencySymbol = $currentBranch->currency_symbol ?: $branding->currency_symbol;

        $availableBranches = $user->branches()
            ->where('branches.is_active', true)
            ->get([
                'branches.id',
                'branches.name',
                'branches.code',
                'branches.city',
                'branches.country',
                'branches.currency_code',
            ])
            ->map(fn (Branch $branch): array => [
                'id' => $branch->id,
                'name' => $branch->name,
                'code' => $branch->code,
                'city' => $branch->city,
                'country' => $branch->country,
                'currency_code' => $branch->currency_code,
            ])
            ->values()
            ->all();

        $branchContext = [
            // Explicit allow-list: never serialize the whole model, because
            // `settings` carries integration secrets (WhatsApp verify token,
            // payment credentials) and would otherwise reach every page.
            'current' => [
                'id' => $currentBranch->id,
                'name' => $currentBranch->name,
                'code' => $currentBranch->code,
                'city' => $currentBranch->city,
                'country' => $currentBranch->country,
                'timezone' => $currentBranch->timezone,
                'currency_code' => $currencyCode,
                'currency_symbol' => $currencySymbol,
                'is_primary' => $currentBranch->is_primary,
                'theme' => is_array($currentBranch->theme) ? $currentBranch->theme : [],
            ],
            'available' => $availableBranches,
            'can_switch' => ! $user->is_global_admin && count($availableBranches) > 1,
        ];

        return $branchContext;
    }
}
