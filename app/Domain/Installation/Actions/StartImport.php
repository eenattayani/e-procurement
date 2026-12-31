<?php

namespace App\Domain\Installation\Actions;

use App\Domain\Administration\Models\User;
use App\Domain\Installation\Jobs\RunImport;
use App\Support\Audit\Audit;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Imports\ImportBatch;
use App\Support\Imports\ImportStatus;

/** Menjalankan impor yang sudah dipratinjau, atau melanjutkan yang terhenti dari baris terakhirnya. */
class StartImport extends ImportAction
{
    public function execute(User $actor, ImportBatch $batch): ImportBatch
    {
        $this->authorize($actor, 'update', $batch);

        return $this->transact($actor, function () use ($actor, $batch): ImportBatch {
            $batch = $this->lock($batch);
            $isFirstRun = $batch->status === ImportStatus::Preview;

            if ($isFirstRun && $batch->success === 0) {
                throw new BusinessRuleException(__('Tidak ada baris yang dapat diimpor. Perbaiki berkasnya, lalu unggah lagi.'));
            }

            $this->transition($batch, ImportStatus::Queued);
            $batch->forceFill(['started_by' => $actor->id, 'error' => null]);

            // Datanya dapat berubah sejak pratinjau, jadi hasilnya dihitung dari awal.
            if ($isFirstRun) {
                $batch->failures()->delete();
                $batch->forceFill(['success' => 0, 'failed' => 0]);
            }

            $batch->save();
            Audit::record('import.started', $batch, new: ['type' => $batch->type, 'total' => $batch->total]);
            RunImport::dispatch($batch->id)->afterCommit();

            return $batch;
        });
    }
}
