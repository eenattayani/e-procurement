<?php

namespace App\Domain\Administration\Actions;

use App\Domain\Administration\Models\Role;
use App\Domain\Administration\Models\User;
use App\Domain\Approval\Models\ApprovalRuleStep;
use App\Domain\Approval\Models\ApprovalStep;
use App\Support\Actions\Action;
use App\Support\Audit\Audit;
use App\Support\Exceptions\BusinessRuleException;

class DeleteRole extends Action
{
    public function execute(User $actor, Role $role): void
    {
        $this->authorize($actor, 'delete', $role);

        $this->transact($actor, function () use ($role): void {
            if ($role->users()->exists()) {
                throw new BusinessRuleException(__('Peran masih dipakai pengguna.'));
            }

            if (ApprovalRuleStep::query()->where('role_id', $role->id)->exists() || ApprovalStep::query()->where('role_id', $role->id)->exists()) {
                throw new BusinessRuleException(__('Peran masih dipakai matriks atau riwayat persetujuan.'));
            }

            Audit::record('role.deleted', $role, ['label' => $role->label, 'permissions' => $role->permissions->pluck('name')->all()]);
            $role->delete();
        });
    }
}
