<?php

namespace App\Filament\Admin\Resources\Vendors\Pages;

use App\Domain\Vendor\Actions\SaveVendor;
use App\Filament\Admin\Resources\Vendors\VendorResource;
use App\Filament\Concerns\RunsActions;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateVendor extends CreateRecord
{
    use RunsActions;

    protected static string $resource = VendorResource::class;

    protected static bool $canCreateAnother = false;

    protected function handleRecordCreation(array $data): Model
    {
        return $this->runAction(fn (): Model => app(SaveVendor::class)->execute(auth()->user(), $data));
    }

    protected function getRedirectUrl(): string
    {
        return VendorResource::getUrl('view', ['record' => $this->getRecord()]);
    }
}
