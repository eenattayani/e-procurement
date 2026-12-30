<?php

namespace App\Domain\Sourcing\Policies;

use App\Domain\Administration\Enums\Permission;
use App\Domain\Administration\Models\User;
use App\Domain\Approval\ApprovalInbox;
use App\Domain\Sourcing\Enums\ParticipantStatus;
use App\Domain\Sourcing\Enums\SourcingStatus;
use App\Domain\Sourcing\Models\SourcingPackage;
use App\Domain\Vendor\Models\VendorUser;
use App\Support\Modules\Module;
use App\Support\Modules\Modules;
use App\Support\Policies\InternalPolicy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Auth\User as Authenticatable;

/**
 * Petugas melihat lewat izin, evaluator lewat penugasan, dan vendor lewat undangan atau tender terbuka di bidang usahanya.
 * Hak lihat paket tidak membuka isi penawaran. Itu diatur BidPolicy.
 */
class SourcingPackagePolicy extends InternalPolicy
{
    protected function viewPermission(): Permission
    {
        return Permission::SourcingView;
    }

    protected function managePermission(): Permission
    {
        return Permission::SourcingManage;
    }

    public function viewAny(Authenticatable $actor): bool
    {
        return $actor instanceof VendorUser ? $actor->is_active : parent::viewAny($actor) || $this->allows($actor, Permission::EvaluationScore);
    }

    /** @param SourcingPackage|null $record */
    public function view(Authenticatable $actor, ?Model $record = null): bool
    {
        if ($record === null || ! $this->isAvailable($record)) {
            return false;
        }

        if ($actor instanceof VendorUser) {
            return $actor->is_active && SourcingPackage::query()->whereKey($record->id)->scopes(['forVendor' => [$actor]])->exists();
        }

        return parent::view($actor, $record)
            || ($actor instanceof User && $actor->is_active && ($this->isMember($actor, $record) || app(ApprovalInbox::class)->involves($actor, $record)));
    }

    /** @param SourcingPackage|null $record */
    public function update(Authenticatable $actor, ?Model $record = null): bool
    {
        return $record !== null && $this->manage($actor, $record) && $record->status === SourcingStatus::Draft;
    }

    /** Semua langkah petugas. Status yang diizinkan diperiksa setiap Action. */
    public function manage(Authenticatable $actor, SourcingPackage $record): bool
    {
        return $this->isAvailable($record) && $this->canManage($actor);
    }

    /** Menyatakan konflik dan menilai, hanya evaluator yang ditugaskan. */
    public function evaluate(Authenticatable $actor, SourcingPackage $record): bool
    {
        return $actor instanceof User && $this->isAvailable($record) && $this->allows($actor, Permission::EvaluationScore) && $this->isMember($actor, $record);
    }

    /** Melaksanakan tender: aanwijzing dan tanya jawab. Panitia yang ditugaskan juga boleh (PRD 2). */
    public function conduct(Authenticatable $actor, SourcingPackage $record): bool
    {
        return $this->manage($actor, $record) || ($record->isTender() && $this->evaluate($actor, $record));
    }

    /** Mendaftar sebagai peserta tender. Kelayakan dan batas waktunya diperiksa RegisterParticipant. */
    public function register(Authenticatable $actor, SourcingPackage $record): bool
    {
        return $actor instanceof VendorUser && $record->isTender() && $this->view($actor, $record);
    }

    /** Bertanya, menawar, dan menarik penawaran. Staf vendor juga boleh, karena merekalah yang menyiapkan penawaran. */
    public function bid(Authenticatable $actor, SourcingPackage $record): bool
    {
        return $actor instanceof VendorUser && $this->view($actor, $record)
            && $record->participants()->where('vendor_id', $actor->vendor_id)->when($record->isTender(), fn ($query) => $query->where('status', ParticipantStatus::Registered))->exists();
    }

    /** Tender hilang dari semua layar dan unduhan saat modulnya mati. Datanya tetap tersimpan (PRD 9.1). */
    private function isAvailable(SourcingPackage $record): bool
    {
        return ! $record->isTender() || app(Modules::class)->isEnabled(Module::Tendering);
    }

    private function isMember(User $actor, SourcingPackage $record): bool
    {
        return $record->members()->where('user_id', $actor->id)->exists();
    }
}
