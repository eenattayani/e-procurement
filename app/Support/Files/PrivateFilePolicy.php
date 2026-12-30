<?php

namespace App\Support\Files;

use App\Domain\Administration\Enums\Permission;
use App\Domain\Administration\Models\User;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Facades\Gate;

/** Hak unduh mengikuti hak lihat dokumen pemilik. Berkas tanpa pemilik hanya untuk konfigurasi. */
class PrivateFilePolicy
{
    public function download(Authenticatable $actor, PrivateFile $file): bool
    {
        if ($file->owner !== null) {
            return Gate::forUser($actor)->allows('view', $file->owner);
        }

        return $file->collection === 'branding'
            && $actor instanceof User
            && $actor->is_active
            && $actor->checkPermissionTo(Permission::ConfigurationView->value, 'web');
    }
}
