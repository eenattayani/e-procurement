<?php

namespace App\Filament\Admin\Resources\Tenders\Pages;

use App\Domain\Tendering\Actions\SaveTender;
use App\Filament\Admin\Resources\Sourcing\Pages\EditPackage;
use App\Filament\Admin\Resources\Tenders\TenderResource;

class EditTender extends EditPackage
{
    protected static string $resource = TenderResource::class;

    protected function saver(): string
    {
        return SaveTender::class;
    }
}
