<?php

use App\Http\Controllers\BrandingController;
use App\Http\Controllers\Settings\CashierOutletController;
use App\Http\Controllers\Settings\ChannelManagerController as ChannelManagerSettingsController;
use App\Http\Controllers\Settings\CurrencyController;
use App\Http\Controllers\Settings\DoorLockGatewayController;
use App\Http\Controllers\Settings\EdgeAgentController;
use App\Http\Controllers\Settings\FxRateController;
use App\Http\Controllers\Settings\MarketingController as MarketingSettingsController;
use App\Http\Controllers\Settings\PaymentConnectionController;
use App\Http\Controllers\Settings\PaymentGuardController;
use App\Http\Controllers\Settings\PaymentOAuthController;
use App\Http\Controllers\Settings\ProfileController;
use App\Http\Controllers\Settings\SecurityController;
use App\Http\Controllers\Settings\SeoController;
use App\Http\Controllers\Settings\SitemapController as SitemapSettingsController;
use App\Http\Controllers\Settings\TaxComplianceController;
use App\Http\Controllers\Settings\WhatsAppController;
use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth'])->group(function () {
    Route::redirect('settings', '/settings/profile');

    Route::get('settings/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('settings/profile', [ProfileController::class, 'update'])->name('profile.update');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::delete('settings/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    Route::get('settings/security', [SecurityController::class, 'edit'])
        ->middleware(RequirePassword::class)
        ->name('security.edit');

    Route::put('settings/password', [SecurityController::class, 'update'])
        ->middleware('throttle:6,1')
        ->name('user-password.update');

    Route::get('settings/appearance', fn () => inertia('settings/Appearance'))->name('appearance.edit');

    // Branding (Global Admin only). Branch theme overrides stay branch-scoped.
    Route::middleware(['auth', 'verified'])->group(function () {
        Route::get('settings/branding', [BrandingController::class, 'edit'])
            ->middleware('platform.owner')
            ->name('branding.edit');
        Route::put('settings/branding', [BrandingController::class, 'update'])
            ->middleware('platform.owner')
            ->name('branding.update');
        Route::put('settings/branding/branch', [BrandingController::class, 'updateBranchTheme'])
            ->middleware('permission:branches.manage')
            ->name('branding.branch.update');
        Route::delete('settings/branding/logo', [BrandingController::class, 'destroyLogo'])
            ->middleware('platform.owner')
            ->name('branding.destroy-logo');
    });

    // Public marketing site settings (Global Admin only)
    Route::middleware(['auth', 'verified'])->group(function () {
        Route::get('settings/marketing', [MarketingSettingsController::class, 'edit'])
            ->middleware('platform.owner')
            ->name('marketing-settings.edit');
        Route::put('settings/marketing', [MarketingSettingsController::class, 'update'])
            ->middleware('platform.owner')
            ->name('marketing-settings.update');
        Route::delete('settings/marketing/wordmark/{variant}', [MarketingSettingsController::class, 'destroyWordmark'])
            ->middleware('platform.owner')
            ->name('marketing-settings.wordmark.destroy');
        Route::delete('settings/marketing/og-image', [MarketingSettingsController::class, 'destroyOgImage'])
            ->middleware('platform.owner')
            ->name('marketing-settings.og-image.destroy');
    });

    // SEO & metadata (Global Admin only)
    Route::middleware(['auth', 'verified'])->group(function () {
        Route::get('settings/seo', [SeoController::class, 'edit'])
            ->middleware('platform.owner')
            ->name('settings.seo.edit');
        Route::put('settings/seo', [SeoController::class, 'update'])
            ->middleware('platform.owner')
            ->name('settings.seo.update');
    });

    // Sitemap configuration (Global Admin only)
    Route::middleware(['auth', 'verified'])->group(function () {
        Route::get('settings/sitemap', [SitemapSettingsController::class, 'edit'])
            ->middleware('platform.owner')
            ->name('settings.sitemap.edit');
        Route::put('settings/sitemap', [SitemapSettingsController::class, 'update'])
            ->middleware('platform.owner')
            ->name('settings.sitemap.update');
    });

    // Channel manager credentials (property-scoped)
    Route::middleware(['auth', 'verified', 'permission:channels.manage'])->group(function () {
        Route::get('settings/channel-manager', [ChannelManagerSettingsController::class, 'index'])
            ->name('settings.channel-manager.index');
        Route::post('settings/channel-manager', [ChannelManagerSettingsController::class, 'store'])
            ->name('settings.channel-manager.store');
        Route::put('settings/channel-manager/{channelProvider}', [ChannelManagerSettingsController::class, 'update'])
            ->name('settings.channel-manager.update');
        Route::delete('settings/channel-manager/{channelProvider}', [ChannelManagerSettingsController::class, 'destroy'])
            ->name('settings.channel-manager.destroy');
    });

    // Currency (Global Admin only)
    Route::middleware(['auth', 'verified'])->group(function () {
        Route::get('settings/currency', [CurrencyController::class, 'edit'])
            ->middleware('platform.owner')
            ->name('currency.edit');
        Route::put('settings/currency', [CurrencyController::class, 'update'])
            ->middleware('platform.owner')
            ->name('currency.update');
        Route::post('settings/fx-rates', [FxRateController::class, 'store'])
            ->middleware('platform.owner')
            ->name('fx-rates.store');
        Route::delete('settings/fx-rates/{fxRate}', [FxRateController::class, 'destroy'])
            ->middleware('platform.owner')
            ->name('fx-rates.destroy');
    });

    // Payment Guard (Global Admin / Settings Manager only)
    Route::middleware(['auth', 'verified'])->group(function () {
        Route::get('settings/payment-guard', [PaymentGuardController::class, 'edit'])
            ->middleware('permission:settings.manage')
            ->name('payment-guard.edit');
        Route::put('settings/payment-guard', [PaymentGuardController::class, 'update'])
            ->middleware('permission:settings.manage')
            ->name('payment-guard.update');
    });

    // Tax & Compliance (NRS E-Invoicing / Afri Invoice)
    Route::middleware(['auth', 'verified', 'permission:fiscal.view'])->group(function () {
        Route::get('settings/tax-compliance', [TaxComplianceController::class, 'edit'])
            ->name('settings.tax-compliance.edit');
        Route::put('settings/tax-compliance', [TaxComplianceController::class, 'update'])
            ->middleware('permission:fiscal.retry')
            ->name('settings.tax-compliance.update');
        Route::post('settings/tax-compliance/test', [TaxComplianceController::class, 'test'])
            ->middleware('permission:fiscal.retry')
            ->name('settings.tax-compliance.test');
    });

    // Hotel payment gateway connections (Paystack / Flutterwave)
    Route::middleware(['auth', 'verified', 'permission:branches.manage'])->group(function () {
        Route::get('settings/payment-connections', [PaymentConnectionController::class, 'index'])
            ->name('payment-connections.index');
        Route::post('settings/payment-connections', [PaymentConnectionController::class, 'store'])
            ->name('payment-connections.store');
        Route::put('settings/payment-connections/{connection}', [PaymentConnectionController::class, 'update'])
            ->name('payment-connections.update');
        Route::delete('settings/payment-connections/{connection}', [PaymentConnectionController::class, 'destroy'])
            ->name('payment-connections.destroy');
        Route::post('settings/payment-connections/{connection}/test', [PaymentConnectionController::class, 'test'])
            ->name('payment-connections.test');
        Route::post('settings/payment-connections/{connection}/webhook-tests', [PaymentConnectionController::class, 'sendWebhookTest'])
            ->name('payment-connections.webhook-tests');
        Route::get('settings/payment-connections/oauth/{provider}/redirect', [PaymentOAuthController::class, 'redirect'])
            ->whereIn('provider', ['stripe', 'paypal'])
            ->name('payment-connections.oauth.redirect');
        Route::get('settings/payment-connections/oauth/{provider}/callback', [PaymentOAuthController::class, 'callback'])
            ->whereIn('provider', ['stripe', 'paypal'])
            ->name('payment-connections.oauth.callback');
    });

    // Door lock gateway (one per property)
    Route::middleware(['auth', 'verified', 'permission:door_lock.manage'])->group(function () {
        Route::get('settings/door-lock', [DoorLockGatewayController::class, 'edit'])
            ->name('door-lock-gateway.edit');
        Route::put('settings/door-lock', [DoorLockGatewayController::class, 'update'])
            ->name('door-lock-gateway.update');
        Route::delete('settings/door-lock', [DoorLockGatewayController::class, 'destroy'])
            ->name('door-lock-gateway.destroy');
    });

    // Edge agents (offline on-premises nodes)
    Route::middleware(['auth', 'verified', 'permission:branches.manage'])->group(function () {
        Route::get('settings/edge-agents', [EdgeAgentController::class, 'index'])
            ->name('edge-agents.index');
        Route::post('settings/edge-agents', [EdgeAgentController::class, 'store'])
            ->name('edge-agents.store');
        Route::post('settings/edge-agents/{agent}/revoke', [EdgeAgentController::class, 'revoke'])
            ->name('edge-agents.revoke');
    });

    // Cashier POS Outlet Access (Outlet Managers only)
    Route::middleware(['auth', 'verified'])->group(function () {
        Route::get('settings/cashier-outlets', [CashierOutletController::class, 'index'])
            ->middleware('permission:outlets.manage')
            ->name('settings.cashier-outlets.index');
        Route::put('settings/cashier-outlets/{cashier}', [CashierOutletController::class, 'update'])
            ->middleware('permission:outlets.manage')
            ->name('settings.cashier-outlets.update');
    });

    // WhatsApp Cloud API (Global Admin only)
    Route::middleware(['auth', 'verified'])->group(function () {
        Route::get('settings/whatsapp', [WhatsAppController::class, 'edit'])
            ->middleware('platform.owner')
            ->name('settings.whatsapp.edit');
        Route::put('settings/whatsapp', [WhatsAppController::class, 'update'])
            ->middleware('platform.owner')
            ->name('settings.whatsapp.update');
    });
});

Route::get('.well-known/passkey-endpoints', function () {
    return response()->json([
        'enroll' => route('security.edit'),
        'manage' => route('security.edit'),
    ]);
})->name('well-known.passkeys');
