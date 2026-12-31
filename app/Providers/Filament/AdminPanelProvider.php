<?php

namespace App\Providers\Filament;

use App\Filament\Admin\NavigationGroup;
use Filament\Panel;
use Filament\PanelProvider;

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
            ->discoverPages(in: app_path('Filament/Admin/Pages'), for: 'App\\Filament\\Admin\\Pages');
    }
}
