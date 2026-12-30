<?php

namespace App\Providers\Filament;

use App\Filament\Vendor\Auth\Register;
use App\Filament\Vendor\Widgets\CompanyStatusWidget;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Widgets\AccountWidget;

class VendorPanelProvider extends PanelProvider
{
    use ConfiguresPanel;

    public function panel(Panel $panel): Panel
    {
        return $this->configure($panel->id('vendor')->path('vendor'))
            ->authGuard('vendor')
            ->authPasswordBroker('vendor_users')
            ->registration(Register::class)
            ->emailVerification()
            ->discoverResources(in: app_path('Filament/Vendor/Resources'), for: 'App\\Filament\\Vendor\\Resources')
            ->discoverPages(in: app_path('Filament/Vendor/Pages'), for: 'App\\Filament\\Vendor\\Pages')
            ->globalSearch(false)
            ->pages([Dashboard::class])
            ->widgets([CompanyStatusWidget::class, AccountWidget::class]);
    }
}
