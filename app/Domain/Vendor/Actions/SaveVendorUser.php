<?php

namespace App\Domain\Vendor\Actions;

use App\Domain\Administration\Models\User;
use App\Domain\Vendor\Enums\VendorUserRole;
use App\Domain\Vendor\Models\Vendor;
use App\Domain\Vendor\Models\VendorUser;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Templates\TemplateCode;
use App\Support\Templates\TemplatedNotification;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Email tidak dapat diubah setelah akun dibuat, karena email adalah bukti kepemilikan akun. */
class SaveVendorUser extends VendorAction
{
    /** @param array<string, mixed> $data */
    public function execute(User|VendorUser $actor, Vendor $vendor, array $data, ?VendorUser $account = null): VendorUser
    {
        $this->authorize($actor, 'update', $vendor);

        if (is_string($data['email'] ?? null)) {
            $data['email'] = Str::lower(trim($data['email']));
        }

        $validated = Validator::make($data, [
            'name' => ['required', 'string', 'max:150'],
            'email' => $account === null
                ? ['required', 'email:rfc', 'max:255', Rule::unique(VendorUser::class, 'email')]
                : ['sometimes', Rule::in([$account->email])],
            'role' => ['required', Rule::enum(VendorUserRole::class)],
            'is_active' => ['required', 'boolean'],
        ], ['email.in' => __('Email akun tidak dapat diubah. Nonaktifkan akun ini lalu buat yang baru.')], [
            'name' => __('Nama'), 'email' => __('Email'), 'role' => __('Peran'),
        ])->validate();

        return $this->transact($actor, function () use ($actor, $vendor, $validated, $account): VendorUser {
            $vendor = $this->lock($vendor);
            $isNew = $account === null;
            $role = $validated['role'] instanceof VendorUserRole ? $validated['role'] : VendorUserRole::from($validated['role']);
            $active = (bool) $validated['is_active'];

            if ($isNew) {
                $account = new VendorUser(['email' => $validated['email'], 'password' => Str::password(40)]);
                $account->forceFill(['vendor_id' => $vendor->id]);
            } else {
                $account = $vendor->users()->lockForUpdate()->findOrFail($account->id);
                $this->guardExisting($actor, $vendor, $account, $role, $active);
            }

            $account->fill(['name' => $validated['name']])->forceFill(['role' => $role, 'is_active' => $active])->save();

            if ($isNew) {
                $this->invite($account);
            }

            return $account;
        });
    }

    private function guardExisting(User|VendorUser $actor, Vendor $vendor, VendorUser $account, VendorUserRole $role, bool $active): void
    {
        if ($actor->is($account) && (! $active || $role !== $account->role)) {
            throw new BusinessRuleException(__('Anda tidak dapat mengubah peran atau menonaktifkan akun sendiri.'));
        }

        $losesOwner = $account->is_active && $account->role === VendorUserRole::Owner && (! $active || $role !== VendorUserRole::Owner);

        if ($actor instanceof VendorUser && $losesOwner
            && $vendor->users()->where(['role' => VendorUserRole::Owner, 'is_active' => true])->whereKeyNot($account->id)->doesntExist()) {
            throw new BusinessRuleException(__('Harus ada minimal satu pengelola aktif.'));
        }
    }

    private function invite(VendorUser $account): void
    {
        $token = Password::broker('vendor_users')->createToken($account);

        $account->notify(new TemplatedNotification(
            TemplateCode::AccountCreated,
            ['email' => $account->email],
            Filament::getPanel('vendor')->getResetPasswordUrl($token, $account),
            __('Buat kata sandi'),
        ));
    }
}
