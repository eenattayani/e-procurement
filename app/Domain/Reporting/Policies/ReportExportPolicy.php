<?php

namespace App\Domain\Reporting\Policies;

use App\Domain\Administration\Enums\Permission;
use App\Domain\Administration\Models\User;
use App\Domain\Reporting\Models\ReportExport;
use App\Domain\Reporting\ReportRegistry;
use App\Support\Policies\InternalPolicy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Auth\User as Authenticatable;

/** Hasil ekspor hanya untuk pemohonnya, dan hanya selama pemohon masih berhak melihat laporannya. */
class ReportExportPolicy extends InternalPolicy
{
    protected function viewPermission(): Permission
    {
        return Permission::AuditView;
    }

    public function viewAny(Authenticatable $actor): bool
    {
        return $actor instanceof User && app(ReportRegistry::class)->visibleTo($actor) !== [];
    }

    /** @param ReportExport|null $record */
    public function view(Authenticatable $actor, ?Model $record = null): bool
    {
        return $actor instanceof User && $record !== null && $record->user_id === $actor->id && $record->definition()?->canView($actor) === true;
    }
}
