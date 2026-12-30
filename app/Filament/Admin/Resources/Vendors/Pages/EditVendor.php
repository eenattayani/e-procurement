<?php

namespace App\Filament\Admin\Resources\Vendors\Pages;

use App\Domain\Vendor\Actions\SaveVendor;
use App\Domain\Vendor\Models\Vendor;
use App\Filament\Admin\Resources\Vendors\VendorResource;
use App\Filament\Concerns\RunsActions;
use App\Filament\Shared\Vendors\VendorForm;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditVendor extends EditRecord
{
    use RunsActions;

    protected static string $resource = VendorResource::class;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        /** @var Vendor $vendor */
        $vendor = $this->getRecord();

        return VendorForm::fill($vendor, $data);
    }

    /** @param Vendor $record */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return $this->runAction(fn (): Model => app(SaveVendor::class)->execute(auth()->user(), $data, $record));
    }

    protected function getRedirectUrl(): string
    {
        return VendorResource::getUrl('view', ['record' => $this->getRecord()]);
    }

    /** Data turunan dikelola di halaman detail. */
    public function getRelationManagers(): array
    {
        return [];
    }
}
