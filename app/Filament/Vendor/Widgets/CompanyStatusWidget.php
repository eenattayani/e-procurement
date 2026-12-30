<?php

namespace App\Filament\Vendor\Widgets;

use App\Filament\Shared\Vendors\VendorInfolist;
use App\Filament\Vendor\Resources\Company\CompanyResource;
use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Filament\Widgets\Widget;

class CompanyStatusWidget extends Widget implements HasActions, HasSchemas
{
    use InteractsWithActions;
    use InteractsWithSchemas;

    protected string $view = 'filament.vendor.company-status';

    protected int|string|array $columnSpan = 'full';

    protected static bool $isLazy = false;

    public function notice(Schema $schema): Schema
    {
        return $schema->components([
            VendorInfolist::vendorNotice(CompanyResource::currentVendor())
                ->actions([Action::make('open')->label(__('Buka profil perusahaan'))->url(CompanyResource::getUrl())]),
        ]);
    }
}
