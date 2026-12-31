<?php

namespace App\Domain\Administration\Actions;

use App\Domain\Administration\Enums\RoleName;
use App\Domain\Administration\Models\Role;
use App\Domain\Administration\Models\User;
use App\Domain\Integration\Actions\RevokeApiToken;
use App\Support\Actions\Action;
use App\Support\Audit\Audit;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Templates\TemplateCode;
use App\Support\Templates\TemplatedNotification;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class SaveUser extends Action
{
    public function __construct(private readonly RevokeApiToken $tokens) {}

    /** @param array{name?: mixed, email?: mixed, division_id?: mixed, is_active?: mixed, roles?: mixed} $data */
    public function execute(User $actor, array $data, ?User $user = null): User
    {
        $this->authorize($actor, $user ? 'update' : 'create', $user ?? User::class);

        if (is_string($data['email'] ?? null)) {
            $data['email'] = Str::lower(trim($data['email']));
        }

        $validated = Validator::make($data, [
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email:rfc', 'max:255', Rule::unique(User::class, 'email')->ignore($user)],
            'division_id' => ['nullable', 'integer', Rule::exists('divisions', 'id')],
            'is_active' => ['required', 'boolean'],
            'roles' => ['present', 'array'],
            'roles.*' => ['string', Rule::exists('roles', 'name')->where('guard_name', 'web')],
        ], attributes: ['name' => __('Nama'), 'email' => __('Email'), 'division_id' => __('Divisi'), 'roles' => __('Peran')])->validate();

        return $this->transact($actor, function () use ($actor, $user, $validated): User {
            // Mengunci peran admin menyerialkan perubahan sehingga admin terakhir tidak dapat hilang bersamaan.
            Role::query()->where('name', RoleName::SuperAdmin->value)->lockForUpdate()->first();

            $isNew = $user === null;
            $user = $isNew ? new User(['password' => Str::password(40)]) : User::query()->lockForUpdate()->findOrFail($user->id);
            $oldRoles = $isNew ? [] : $this->sorted($user->getRoleNames()->all());
            $newRoles = $this->sorted($validated['roles']);

            if (! $isNew) {
                $this->guardExisting($actor, $user, (bool) $validated['is_active'], $oldRoles, $newRoles);
            }

            $user->fill([...collect($validated)->except('roles')->all()])->save();

            if (! $isNew && ! $user->is_active) {
                $this->tokens->revokeAll($user);
            }

            if ($oldRoles !== $newRoles) {
                $user->syncRoles($newRoles);
                Audit::record('user.roles_changed', $user, ['roles' => $oldRoles], ['roles' => $newRoles]);
            }

            if ($isNew) {
                $this->invite($user);
            }

            return $user;
        });
    }

    /**
     * @param  list<string>  $oldRoles
     * @param  list<string>  $newRoles
     */
    private function guardExisting(User $actor, User $user, bool $active, array $oldRoles, array $newRoles): void
    {
        if ($actor->is($user) && (! $active || $oldRoles !== $newRoles)) {
            throw new BusinessRuleException(__('Anda tidak dapat mengubah peran atau menonaktifkan akun sendiri.'));
        }

        $losesAdmin = $user->is_active
            && in_array(RoleName::SuperAdmin->value, $oldRoles, true)
            && (! $active || ! in_array(RoleName::SuperAdmin->value, $newRoles, true));

        if ($losesAdmin && User::query()->role(RoleName::SuperAdmin->value)->where('is_active', true)->whereKeyNot($user->id)->doesntExist()) {
            throw new BusinessRuleException(__('Harus ada minimal satu Super Administrator aktif.'));
        }
    }

    private function invite(User $user): void
    {
        $token = Password::broker('users')->createToken($user);

        $user->notify(new TemplatedNotification(
            TemplateCode::AccountCreated,
            ['email' => $user->email],
            Filament::getPanel('admin')->getResetPasswordUrl($token, $user),
            __('Buat kata sandi'),
        ));
    }

    /**
     * @param  array<array-key, string>  $roles
     * @return list<string>
     */
    private function sorted(array $roles): array
    {
        $roles = array_values(array_unique($roles));
        sort($roles);

        return $roles;
    }
}
