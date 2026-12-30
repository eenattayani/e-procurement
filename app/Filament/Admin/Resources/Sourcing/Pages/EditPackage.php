<?php

namespace App\Filament\Admin\Resources\Sourcing\Pages;

use App\Domain\Sourcing\Actions\SavePackage;
use App\Domain\Sourcing\Models\SourcingPackage;
use App\Filament\Admin\Resources\Sourcing\PackageForm;
use App\Filament\Admin\Resources\Sourcing\SourcingResource;
use App\Filament\Concerns\RunsActions;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditPackage extends EditRecord
{
    use RunsActions;

    protected static string $resource = SourcingResource::class;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        /** @var SourcingPackage $package */
        $package = $this->getRecord();

        return PackageForm::fill($package, $data);
    }

    /** @param SourcingPackage $record */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return $this->runAction(fn (): Model => app($this->saver())->execute(auth()->user(), $data, $record));
    }

    /** @return class-string<SavePackage> */
    protected function saver(): string
    {
        return SavePackage::class;
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('view', ['record' => $this->getRecord()]);
    }

    public function getRelationManagers(): array
    {
        return [];
    }
}
