<?php

namespace App\Filament\Vendor\Resources\Contracts\Pages;

use App\Filament\Vendor\Resources\Contracts\ContractResource;
use Filament\Resources\Pages\ViewRecord;

class ViewContract extends ViewRecord
{
    protected static string $resource = ContractResource::class;
}
