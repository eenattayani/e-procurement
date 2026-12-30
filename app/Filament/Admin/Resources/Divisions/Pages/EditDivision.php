<?php

namespace App\Filament\Admin\Resources\Divisions\Pages;

use App\Domain\Administration\Actions\SaveDivision;
use App\Domain\Administration\Models\Division;
use App\Filament\Admin\Resources\Divisions\DivisionResource;
use App\Filament\Concerns\RunsActions;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditDivision extends EditRecord
{
    use RunsActions;

    protected static string $resource = DivisionResource::class;

    /** @param Division $record */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return $this->runAction(fn (): Model => app(SaveDivision::class)->execute(auth()->user(), $data, $record));
    }
}
