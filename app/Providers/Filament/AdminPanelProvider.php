<?php

namespace App\Providers\Filament;

use App\Filament\Admin\NavigationGroup;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\View\PanelsRenderHook;
use Illuminate\Contracts\View\View;

class AdminPanelProvider extends PanelProvider
{
    use ConfiguresPanel;

    public function panel(Panel $panel): Panel
    {
        return $this->configure($panel->default()->id('admin')->path('admin'))
            ->authGuard('web')
            ->authPasswordBroker('users')
            ->navigationGroups(NavigationGroup::class)
            ->discoverResources(in: app_path('Filament/Admin/Resources'), for: 'App\\Filament\\Admin\\Resources')
            ->discoverPages(in: app_path('Filament/Admin/Pages'), for: 'App\\Filament\\Admin\\Pages')
            ->renderHook(PanelsRenderHook::SIDEBAR_FOOTER, fn (): View => view('version'));
    }
}
