<?php

namespace App\Filament\Admin\Resources\Tenders\Pages;

use App\Filament\Admin\Resources\Sourcing\Pages\EvaluatePackage;
use App\Filament\Admin\Resources\Tenders\TenderResource;

class EvaluateTender extends EvaluatePackage
{
    protected static string $resource = TenderResource::class;
}
