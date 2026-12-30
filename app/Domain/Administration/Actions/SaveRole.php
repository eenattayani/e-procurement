<?php

namespace App\Domain\Administration\Actions;

use App\Domain\Administration\Enums\Permission;
use App\Domain\Administration\Models\Role;
use App\Domain\Administration\Models\User;
use App\Support\Actions\Action;
use App\Support\Audit\Audit;
use App\Support\Exceptions\BusinessRuleException;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class SaveRole extends Action
{
    /** @param array{label?: mixed, permissions?: mixed} $data */
    public function execute(User $actor, array $data, ?Role $role = null): Role
    {
        $this->authorize($actor, $role ? 'update' : 'create', $role ?? Role::class);

        if ($role?->isSuperAdmin()) {
            throw new BusinessRuleException(__('Izin Super Administrator tidak dapat diubah agar akses konfigurasi tidak hilang.'));
        }

        $validated = Validator::make($data, [
            'label' => ['required', 'string', 'max:100', Rule::unique('roles', 'label')->ignore($role)],
            'permissions' => ['present', 'array'],
            'permissions.*' => ['string', Rule::enum(Permission::class)],
        ], attributes: ['label' => __('Nama peran'), 'permissions' => __('Izin')])->validate();

        /** @var list<string> $permissions */
        $permissions = $validated['permissions'];
        sort($permissions);

        return $this->transact($actor, function () use ($role, $validated, $permissions): Role {
            $isNew = $role === null;
            $role ??= new Role(['name' => 'custom_'.Str::lower((string) Str::ulid())]);
            $old = $isNew ? [] : ['label' => $role->label, 'permissions' => $role->permissions->pluck('name')->sort()->values()->all()];

            $role->forceFill(['label' => $validated['label']])->save();
            $role->syncPermissions($permissions);

            Audit::record($isNew ? 'role.created' : 'role.updated', $role, $old, [
                'label' => $role->label,
                'permissions' => $permissions,
            ]);

            return $role;
        });
    }
}
