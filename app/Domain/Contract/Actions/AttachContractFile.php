<?php

namespace App\Domain\Contract\Actions;

use App\Domain\Administration\Models\User;
use App\Domain\Approval\DocumentContributors;
use App\Domain\Contract\Enums\ContractStatus;
use App\Domain\Contract\Models\Contract;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Files\PrivateFile;
use App\Support\Files\StorePrivateFile;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

/** Selama draft, atau setelah berlaku untuk menambah salinan bertanda tangan. Tidak saat menunggu persetujuan. */
class AttachContractFile extends ContractAction
{
    private const int MAX_FILES = 30;

    public function __construct(private readonly StorePrivateFile $files, private readonly DocumentContributors $contributors) {}

    public function execute(User $actor, Contract $contract, mixed $file): PrivateFile
    {
        $this->authorize($actor, 'manage', $contract);

        if (! $file instanceof UploadedFile) {
            throw ValidationException::withMessages(['file' => __('Pilih berkas lebih dulu.')]);
        }

        return $this->transact($actor, function () use ($actor, $contract, $file): PrivateFile {
            $contract = $this->lock($contract, ContractStatus::Draft, ContractStatus::Active, ContractStatus::Expired);

            if ($contract->attachments()->count() >= self::MAX_FILES) {
                throw new BusinessRuleException(__('Paling banyak :max dokumen per kontrak.', ['max' => self::MAX_FILES]));
            }

            // Salinan bertanda tangan setelah kontrak berlaku bukan isi yang disetujui.
            if ($contract->status === ContractStatus::Draft) {
                $this->contributors->record($actor, $contract);
            }

            return $this->files->execute($actor, $file, 'contract', $contract);
        });
    }
}
