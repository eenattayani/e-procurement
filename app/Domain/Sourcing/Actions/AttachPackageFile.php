<?php

namespace App\Domain\Sourcing\Actions;

use App\Domain\Administration\Models\User;
use App\Domain\Approval\DocumentContributors;
use App\Domain\Sourcing\Enums\SourcingStatus;
use App\Domain\Sourcing\Models\SourcingPackage;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Files\PrivateFile;
use App\Support\Files\StorePrivateFile;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

/** Dokumen untuk semua peserta, misalnya spesifikasi. Terkunci setelah dipublikasikan agar semua peserta memakai dokumen yang sama. */
class AttachPackageFile extends SourcingAction
{
    private const int MAX_FILES = 20;

    public function __construct(private readonly StorePrivateFile $storeFile, private readonly DocumentContributors $contributors) {}

    public function execute(User $actor, SourcingPackage $package, mixed $file): PrivateFile
    {
        $this->authorize($actor, 'update', $package);

        if (! $file instanceof UploadedFile) {
            throw ValidationException::withMessages(['file' => __('Pilih berkas lebih dulu.')]);
        }

        return $this->transact($actor, function () use ($actor, $package, $file): PrivateFile {
            $package = $this->lock($package, SourcingStatus::Draft);

            if ($package->attachments()->count() >= self::MAX_FILES) {
                throw new BusinessRuleException(__('Paling banyak :max dokumen per paket.', ['max' => self::MAX_FILES]));
            }

            $this->contributors->record($actor, $package);

            return $this->storeFile->execute($actor, $file, 'sourcing', $package);
        });
    }
}
