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
        return __('Disimpan sebagai draft. Dokumen untuk peserta ditambahkan di halaman berikutnya, lalu RFQ dipublikasikan dari sana.');
    }

    protected function handleRecordCreation(array $data): Model
    {
        return $this->runAction(fn (): Model => app(SavePackage::class)->execute(auth()->user(), $data));
    }

    protected function getRedirectUrl(): string
    {
        return SourcingResource::getUrl('view', ['record' => $this->getRecord()]);
    }
}
