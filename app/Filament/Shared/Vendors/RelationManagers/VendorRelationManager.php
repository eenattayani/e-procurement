<?php

namespace App\Filament\Shared\Vendors\RelationManagers;

use App\Domain\Administration\Models\User;
use App\Domain\Vendor\Models\Vendor;
use App\Domain\Vendor\Models\VendorUser;
use App\Filament\Concerns\RunsActions;
use Closure;
use Filament\Facades\Filament;
use Filament\Resources\RelationManagers\RelationManager;
use Illuminate\Support\Facades\Gate;

/** Tabel data vendor yang sama untuk panel internal dan portal. Hak akses tetap dari Policy. */
abstract class VendorRelationManager extends RelationManager
{
    use RunsActions;

    public function isReadOnly(): bool
    {
        return false;
    }

    protected function vendor(): Vendor
    {
        /** @var Vendor */
        return $this->getOwnerRecord();
    }

    protected function actor(): User|VendorUser
    {
        /** @var User|VendorUser */
        return Filament::auth()->user();
    }

    /** Untuk aksi khusus petugas. Akun vendor yang memaksa memanggilnya ditolak. */
    protected function staff(): User
    {
        $actor = $this->actor();
        abort_unless($actor instanceof User, 403);

        return $actor;
    }

    protected function isPortal(): bool
    {
        return $this->actor() instanceof VendorUser;
    }

    /**
     * Menjalankan Action lalu meminta halaman memuat ulang status dan linimasa vendor.
     *
     * @template TResult
     *
     * @param  Closure(): TResult  $callback
     * @return TResult
     */
    protected function change(Closure $callback): mixed
    {
        $result = self::runInModal($callback);
        $this->dispatch('vendor-changed');

        return $result;
    }

    protected function canChange(): bool
    {
        return Gate::forUser($this->actor())->allows('update', $this->vendor())
            && (! $this->isPortal() || $this->vendor()->status->acceptsVendorChanges());
    }
}
