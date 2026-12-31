<?php

namespace App\Domain\Sourcing\Actions;

use App\Domain\Administration\Models\User;
use App\Domain\Approval\DocumentContributors;
use App\Domain\Sourcing\Enums\SourcingStatus;
use App\Domain\Sourcing\Models\SourcingPackage;
use App\Support\Audit\Audit;
use App\Support\Files\PrivateFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class RemovePackageFile extends SourcingAction
{
    public function __construct(private readonly DocumentContributors $contributors) {}

    public function execute(User $actor, SourcingPackage $package, PrivateFile $file): void
    {
        $this->authorize($actor, 'update', $package);

        $this->transact($actor, function () use ($actor, $package, $file): void {
            $file = $this->lock($package, SourcingStatus::Draft)->attachments()->findOrFail($file->id);
            Audit::record('sourcing.file_removed', $package, ['original_name' => $file->original_name, 'sha256' => $file->sha256]);
            $this->contributors->record($actor, $package);
            $file->delete();

            DB::afterCommit(fn () => Storage::disk($file->disk)->delete($file->path));
        });
    }
}
