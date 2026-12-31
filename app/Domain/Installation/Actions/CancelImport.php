<?php

namespace App\Domain\Installation\Actions;

use App\Domain\Administration\Models\User;
use App\Support\Audit\Audit;
use App\Support\Imports\ImportBatch;
use App\Support\Imports\ImportStatus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** Membuang pratinjau. Berkasnya ikut dihapus karena dapat memuat data pribadi yang tidak jadi dipakai. */
class CancelImport extends ImportAction
{
    public function execute(User $actor, ImportBatch $batch): void
    {
        $this->authorize($actor, 'update', $batch);

        $this->transact($actor, function () use ($batch): void {
            $batch = $this->lock($batch);
            $this->transition($batch, ImportStatus::Cancelled);
            $batch->failures()->delete();
            $file = $batch->file;

            if ($file !== null) {
                $file->delete();
                DB::afterCommit(fn () => Storage::disk($file->disk)->delete($file->path));
            }

            Audit::record('import.cancelled', $batch, new: ['type' => $batch->type]);
        });
    }
}
