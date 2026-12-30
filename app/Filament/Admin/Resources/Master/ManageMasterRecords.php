<?php

namespace App\Filament\Admin\Resources\Master;

use Filament\Resources\Pages\ManageRecords;

abstract class ManageMasterRecords extends ManageRecords
{
    protected function getHeaderActions(): array
    {
        /** @var class-string<MasterResource> $resource */
        $resource = static::getResource();

        return [$resource::createAction()];
    }
}
