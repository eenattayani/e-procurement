<?php

namespace App\Domain\Requisition\Actions;

use App\Domain\Administration\Models\User;
use App\Domain\Requisition\Models\PurchaseRequisition;
use App\Support\Audit\Audit;
use App\Support\Files\PrivateFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** Hanya selama PR masih dapat diubah. Lampiran yang ikut disetujui tidak pernah dihapus. */
class RemoveRequisitionFile extends RequisitionAction
{
    public function execute(User $actor, PurchaseRequisition $requisition, PrivateFile $file): void
    {
        $this->authorize($actor, 'update', $requisition);

        $this->transact($actor, function () use ($requisition, $file): void {
            $file = $this->lockEditable($requisition)->attachments()->findOrFail($file->id);
            Audit::record('requisition.file_removed', $requisition, ['original_name' => $file->original_name, 'sha256' => $file->sha256]);
            $file->delete();

            DB::afterCommit(fn () => Storage::disk($file->disk)->delete($file->path));
        });
    }
}
