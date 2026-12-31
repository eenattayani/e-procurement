<?php

namespace App\Domain\Contract\Actions;

use App\Domain\Administration\Models\User;
use App\Domain\Approval\DocumentContributors;
use App\Domain\Contract\Enums\ContractStatus;
use App\Domain\Contract\Models\Contract;
use App\Support\Audit\Audit;
use App\Support\Files\PrivateFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** Hanya selama draft. Dokumen yang ikut disetujui tidak pernah dihapus. */
class RemoveContractFile extends ContractAction
{
    public function __construct(private readonly DocumentContributors $contributors) {}

    public function execute(User $actor, Contract $contract, PrivateFile $file): void
    {
        $this->authorize($actor, 'update', $contract);

        $this->transact($actor, function () use ($actor, $contract, $file): void {
            $file = $this->lock($contract, ContractStatus::Draft)->attachments()->findOrFail($file->id);
            Audit::record('contract.file_removed', $contract, ['original_name' => $file->original_name, 'sha256' => $file->sha256], properties: ['note' => $file->original_name]);
            $this->contributors->record($actor, $contract);
            $file->delete();
            DB::afterCommit(fn () => Storage::disk($file->disk)->delete($file->path));
        });
    }
}
