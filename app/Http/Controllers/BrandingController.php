<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateBrandingRequest;
use App\Models\Branch;
use App\Models\Branding;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class BrandingController extends Controller
{
    public function edit(): Response
    {
        $branding = Branding::instance();

        return Inertia::render('settings/Branding', [
            'branding' => [
                'app_name' => $branding->app_name,
                'logo_url' => $branding->logo_url,
                'primary_color' => $branding->primary_color,
                'secondary_color' => $branding->secondary_color,
                'accent_color' => $branding->accent_color,
                'welcome_message' => $branding->welcome_message,
                'footer_text' => $branding->footer_text,
                'custom_css' => $branding->custom_css,
                'enabled_modules' => $branding->enabled_modules ?? Branding::AVAILABLE_MODULES,
            ],
            'availableModules' => Branding::AVAILABLE_MODULES,
        ]);
    }

    public function update(UpdateBrandingRequest $request): RedirectResponse
    {
        $branding = Branding::instance();

        $branding->update([
            'app_name' => $request->input('app_name'),
            'primary_color' => $request->input('primary_color'),
            'secondary_color' => $request->input('secondary_color'),
            'accent_color' => $request->input('accent_color'),
            'welcome_message' => $request->input('welcome_message'),
            'footer_text' => $request->input('footer_text'),
            'custom_css' => $this->sanitizeCustomCss($request->input('custom_css')),
            'enabled_modules' => $request->has('enabled_modules')
                ? $request->input('enabled_modules', [])
                : $branding->enabled_modules,
        ]);

        if ($request->hasFile('logo')) {
            $branding->setLogo($request->file('logo'));
        }

        return $this->flashSuccess('Branding updated successfully.');
    }

    public function destroyLogo(): RedirectResponse
    {
        $branding = Branding::instance();
        $branding->deleteLogo();

        return $this->flashSuccess('Logo removed successfully.');
    }

    public function updateBranchTheme(Request $request): RedirectResponse
    {
        /** @var array{primary_color?: string|null, secondary_color?: string|null, accent_color?: string|null, welcome_message?: string|null} $validated */
        $validated = $request->validate([
            'primary_color' => ['nullable', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'secondary_color' => ['nullable', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'accent_color' => ['nullable', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'welcome_message' => ['nullable', 'string', 'max:1000'],
        ]);

        $branch = $request->get('_branch') ?? $request->user()?->currentBranch;
        abort_unless($branch instanceof Branch, 404, 'No active branch selected.');

        $theme = array_filter(
            [
                'primary_color' => $validated['primary_color'] ?? null,
                'secondary_color' => $validated['secondary_color'] ?? null,
                'accent_color' => $validated['accent_color'] ?? null,
                'welcome_message' => $validated['welcome_message'] ?? null,
            ],
            fn (?string $value): bool => $value !== null && $value !== '',
        );

        $branch->update(['theme' => $theme === [] ? null : $theme]);

        return $this->flashSuccess('Branch theme updated successfully.');
    }

    /**
     * Strip the constructs that turn a stylesheet into a script or a remote
     * fetch. `custom_css` is rendered on every page, so this is a stored-XSS
     * boundary, not a cosmetic one.
     */
    private function sanitizeCustomCss(mixed $css): ?string
    {
        if (! is_string($css) || trim($css) === '') {
            return null;
        }

        $css = preg_replace('/<\/?style[^>]*>/i', '', $css) ?? '';
        $css = preg_replace('/@import[^;]+;?/i', '', $css) ?? '';
        $css = preg_replace('/expression\s*\(/i', '', $css) ?? '';
        $css = preg_replace('/url\s*\(\s*[\'"]?\s*(?:javascript|data|vbscript):[^)]*\)/i', 'url()', $css) ?? '';

        $css = trim($css);

        return $css === '' ? null : $css;
    }
}
