<?php

namespace App\Domain\Receiving\Actions;

use App\Domain\Administration\Models\User;
use App\Domain\Receiving\Enums\ReceiptStatus;
use App\Domain\Receiving\Models\Receipt;
use App\Support\Audit\Audit;
use App\Support\Files\PrivateFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class RemoveReceiptFile extends ReceiptAction
{
    public function execute(User $actor, Receipt $receipt, PrivateFile $file): void
    {
        $this->authorize($actor, 'manage', $receipt);

        $this->transact($actor, function () use ($actor, $receipt, $file): void {
            [, $receipt] = $this->lock($actor, $receipt, ReceiptStatus::Draft, ReceiptStatus::Inspected);
            $file = $receipt->files()->findOrFail($file->id);
            Audit::record('receipt.file_removed', $receipt, ['original_name' => $file->original_name, 'sha256' => $file->sha256], properties: ['note' => $file->original_name]);
            $file->delete();
            DB::afterCommit(fn () => Storage::disk($file->disk)->delete($file->path));
        });
    }
}
