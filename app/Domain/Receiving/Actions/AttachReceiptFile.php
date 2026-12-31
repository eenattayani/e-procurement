<?php

namespace App\Domain\Receiving\Actions;

use App\Domain\Administration\Models\User;
use App\Domain\Receiving\Enums\ReceiptFileKind;
use App\Domain\Receiving\Enums\ReceiptStatus;
use App\Domain\Receiving\Models\Receipt;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Files\PrivateFile;
use App\Support\Files\StorePrivateFile;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

/** Surat jalan dan foto, sampai penerimaan disahkan. */
class AttachReceiptFile extends ReceiptAction
{
    private const int MAX_FILES = 30;

    public function __construct(private readonly StorePrivateFile $files) {}

    public function execute(User $actor, Receipt $receipt, mixed $file, ReceiptFileKind $kind): PrivateFile
    {
        $this->authorize($actor, 'manage', $receipt);

        if (! $file instanceof UploadedFile || $kind === ReceiptFileKind::Minutes) {
            throw ValidationException::withMessages(['file' => __('Pilih berkas lebih dulu.')]);
        }

        return $this->transact($actor, function () use ($actor, $receipt, $file, $kind): PrivateFile {
            [, $receipt] = $this->lock($actor, $receipt, ReceiptStatus::Draft, ReceiptStatus::Inspected);

            if ($receipt->files()->count() >= self::MAX_FILES) {
                throw new BusinessRuleException(__('Paling banyak :max berkas per penerimaan.', ['max' => self::MAX_FILES]));
            }

            return $this->files->execute($actor, $file, $kind->value, $receipt, $kind->allowedTypes());
        });
    }
}
