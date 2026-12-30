<?php

namespace App\Filament\Admin\Resources\Tenders\Pages;

use App\Filament\Admin\Resources\Sourcing\Pages\ListPackages;
use App\Filament\Admin\Resources\Tenders\TenderResource;

class ListTenders extends ListPackages
{
    protected static string $resource = TenderResource::class;
}
