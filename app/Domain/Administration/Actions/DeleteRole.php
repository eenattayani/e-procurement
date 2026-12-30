<?php

namespace App\Domain\Administration\Actions;

use App\Domain\Administration\Models\Role;
use App\Domain\Administration\Models\User;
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

            Audit::record('role.deleted', $role, ['label' => $role->label, 'permissions' => $role->permissions->pluck('name')->all()]);
            $role->delete();
        });
    }
}
