<?php

namespace App\Domain\Installation\Actions;

use App\Support\Actions\Action;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Imports\ImportBatch;
use App\Support\Imports\ImportStatus;

abstract class ImportAction extends Action
{
    protected function lock(ImportBatch $batch): ImportBatch
    {
        return ImportBatch::query()->lockForUpdate()->findOrFail($batch->id);
    }

    protected function transition(ImportBatch $batch, ImportStatus $to): void
    {
        if (! in_array($to, $batch->status->allowedTransitions(), true)) {
            throw new BusinessRuleException(__('Impor berstatus :status tidak dapat diproses lagi.', ['status' => $batch->status->label()]));
        }

        $batch->forceFill(['status' => $to])->save();
    }
}
