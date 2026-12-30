<?php

namespace App\Domain\Requisition\Actions;

use App\Domain\Administration\Models\User;
use App\Domain\Requisition\Models\PurchaseRequisition;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Files\PrivateFile;
use App\Support\Files\StorePrivateFile;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

class AttachRequisitionFile extends RequisitionAction
{
    private const int MAX_FILES = 20;

    public function __construct(private readonly StorePrivateFile $storeFile) {}

    public function execute(User $actor, PurchaseRequisition $requisition, mixed $file): PrivateFile
    {
        $this->authorize($actor, 'update', $requisition);

        if (! $file instanceof UploadedFile) {
            throw ValidationException::withMessages(['file' => __('Pilih berkas lebih dulu.')]);
        }

        return $this->transact($actor, function () use ($actor, $requisition, $file): PrivateFile {
            $requisition = $this->lockEditable($requisition);

            if ($requisition->attachments()->count() >= self::MAX_FILES) {
                throw new BusinessRuleException(__('Paling banyak :max lampiran per PR.', ['max' => self::MAX_FILES]));
            }

            return $this->storeFile->execute($actor, $file, 'requisition', $requisition);
        });
    }
}
