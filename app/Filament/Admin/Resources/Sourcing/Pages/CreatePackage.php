<?php

namespace App\Filament\Admin\Resources\Sourcing\Pages;

use App\Domain\Sourcing\Actions\SavePackage;
use App\Filament\Admin\Resources\Sourcing\SourcingResource;
use App\Filament\Concerns\RunsActions;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreatePackage extends CreateRecord
{
    use RunsActions;

    protected static string $resource = SourcingResource::class;

    protected static bool $canCreateAnother = false;

    public function getSubheading(): string
    {
        return __('Disimpan sebagai draft. Dokumen untuk peserta ditambahkan di halaman berikutnya, lalu paket dipublikasikan dari sana.');
    }

    protected function handleRecordCreation(array $data): Model
    {
        return $this->runAction(fn (): Model => app($this->saver())->execute(auth()->user(), $data));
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
}
