<?php

namespace App\Filament\Admin\Resources\Requisitions\Pages;

use App\Domain\Requisition\Actions\SaveRequisition;
use App\Filament\Admin\Resources\Requisitions\RequisitionResource;
use App\Filament\Concerns\RunsActions;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateRequisition extends CreateRecord
{
    use RunsActions;

    protected static string $resource = RequisitionResource::class;

    protected static bool $canCreateAnother = false;

    public function getSubheading(): string
    {
        return __('Disimpan sebagai draft. Lampiran ditambahkan di halaman berikutnya, lalu PR diajukan dari sana.');
    }

    protected function handleRecordCreation(array $data): Model
    {
        return $this->runAction(fn (): Model => app(SaveRequisition::class)->execute(auth()->user(), $data));
    }

    protected function getRedirectUrl(): string
    {
        return RequisitionResource::getUrl('view', ['record' => $this->getRecord()]);
    }
}
