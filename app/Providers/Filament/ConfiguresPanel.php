<?php

namespace App\Providers\Filament;

use App\Filament\Auth\EditProfile;
use App\Filament\Auth\EnsureRequiredMfaIsEnabled;
use App\Filament\Auth\Login;
use App\Filament\Auth\ResetPassword;
use App\Filament\Shared\InitialsAvatar;
use App\Http\Controllers\BrandingController;
use App\Support\Settings\Settings;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Panel;
use Filament\Support\Colors\Color;
use Filament\View\PanelsRenderHook;
use Illuminate\Contracts\View\View;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

/** Pengaturan yang sama untuk panel internal dan vendor. */
trait ConfiguresPanel
{
    protected function configure(Panel $panel): Panel
    {
        return $panel
            ->login(Login::class)
            ->passwordReset(resetAction: ResetPassword::class)
            ->profile(EditProfile::class, isSimple: false)
            ->multiFactorAuthentication([AppAuthentication::make()->recoverable()], isRequired: true)
            ->multiFactorAuthenticationRequiredMiddlewareName(EnsureRequiredMfaIsEnabled::class)
            ->strictAuthorization()
            ->defaultAvatarProvider(InitialsAvatar::class)
            ->databaseNotifications()
            ->databaseTransactions()
            ->brandName(fn (): string => app(Settings::class)->string('identity.product_name'))
            ->brandLogo(fn (): ?string => BrandingController::url('logo'))
            ->brandLogoHeight('2.25rem')
            ->favicon(fn (): ?string => BrandingController::url('favicon'))
            // Palet ini berpusat pada warna merek. Color::hex() mengabaikan tingkat gelapnya.
            ->colors(fn (): array => ['primary' => Color::generateV3Palette(app(Settings::class)->string('identity.primary_color'))])
            ->renderHook(PanelsRenderHook::BODY_START, fn (): View => view('demo-banner'))
            ->viteTheme('resources/css/filament/theme.css')
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([Authenticate::class]);
    }
}
