<?php

namespace App\Filament\Vendor\Resources\Company\Pages;

use App\Domain\Vendor\Actions\SaveVendor;
use App\Domain\Vendor\Models\Vendor;
use App\Filament\Concerns\RunsActions;
use App\Filament\Shared\Vendors\VendorForm;
use App\Filament\Vendor\Resources\Company\CompanyResource;
use Filament\Facades\Filament;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;

class EditCompany extends EditRecord
{
    use RunsActions;

    protected static string $resource = CompanyResource::class;

    public function mount(int|string|null $record = null): void
    {
        parent::mount(CompanyResource::currentVendor()->id);
    }

    public function getTitle(): string|Htmlable
    {
        return __('Ubah profil perusahaan');
    }

    public function getBreadcrumbs(): array
    {
        return [];
    }

    public function getRelationManagers(): array
    {
        return [];
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        /** @var Vendor $vendor */
        $vendor = $this->getRecord();

        return VendorForm::fill($vendor, $data);
    }

    /** @param Vendor $record */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return $this->runAction(fn (): Model => app(SaveVendor::class)->execute(Filament::auth()->user(), $data, $record));
    }

    protected function getRedirectUrl(): string
    {
        return CompanyResource::getUrl();
    }
}
