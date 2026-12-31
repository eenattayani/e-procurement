<?php

namespace App\Domain\Administration\Actions;

use App\Domain\Administration\Enums\RoleName;
use App\Domain\Administration\Models\Role;
use App\Domain\Administration\Models\User;
use App\Domain\Installation\InstallationState;
use App\Support\Actions\Action;
use App\Support\Audit\Audit;
use App\Support\Exceptions\BusinessRuleException;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use SensitiveParameter;

/** Hanya berlaku selama aplikasi belum dipasang. Dipakai perintah artisan dan wizard instalasi, lalu mengunci keduanya. */
class CreateInitialAdmin extends Action
{
    public function __construct(private readonly InstallationState $installation) {}

    public function execute(string $name, string $email, #[SensitiveParameter] string $password): User
    {
        $validated = Validator::make(compact('name', 'email', 'password'), [
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email:rfc', 'max:255', 'unique:users,email'],
            'password' => ['required', Password::defaults()],
        ], attributes: ['name' => __('Nama'), 'email' => __('Email'), 'password' => __('Kata sandi')])->validate();

        return $this->transact(null, function () use ($validated): User {
            $role = Role::query()->where('name', RoleName::SuperAdmin->value)->lockForUpdate()->firstOrFail();

            if ($role->users()->exists()) {
                throw new BusinessRuleException(__('Super Administrator sudah ada. Tambahkan pengguna lewat panel admin.'));
            }

            $user = User::query()->create($validated);
            $user->assignRole($role);
            $this->installation->lock();
            Audit::record('user.initial_admin_created', $user);

            return $user;
        });
    }
}
