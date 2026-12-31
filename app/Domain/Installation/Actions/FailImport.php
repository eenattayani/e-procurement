<?php

namespace App\Domain\Installation\Actions;

use App\Domain\Installation\Enums\ImportType;
use App\Support\Audit\Audit;
use App\Support\Imports\ImportBatch;
use App\Support\Imports\ImportStatus;
use App\Support\Templates\TemplateCode;
use App\Support\Templates\TemplatedNotification;
use Illuminate\Auth\Access\AuthorizationException;
use Throwable;

/** Baris yang sudah masuk tetap tersimpan. Galat teknis hanya masuk log. */
class FailImport extends ImportAction
{
    public function execute(ImportBatch $batch, ?Throwable $cause = null): void
    {
        $reason = $cause instanceof AuthorizationException ? $cause->getMessage() : __('Terjadi gangguan. Baris yang sudah masuk tetap tersimpan, dan impor dapat dilanjutkan.');

        $this->transact(null, function () use ($batch, $reason): void {
            $batch = $this->lock($batch);

            if ($batch->status !== ImportStatus::Queued) {
                return;
            }

            $this->transition($batch, ImportStatus::Failed);
            $batch->forceFill(['error' => $reason])->save();
            Audit::record('import.failed', $batch, new: ['type' => $batch->type, 'processed_row' => $batch->processed_row]);
            $batch->starter?->notify(new TemplatedNotification(TemplateCode::ImportFailed, [
                'jenis' => ImportType::from($batch->type)->label(), 'masuk' => (string) $batch->success, 'alasan' => $reason,
            ], route('filament.admin.resources.data-imports.view', $batch), __('Buka impor')));
        });
    }
}
