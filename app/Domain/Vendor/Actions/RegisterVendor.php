<?php

namespace App\Domain\Vendor\Actions;

use App\Domain\Vendor\Enums\VendorStatus;
use App\Domain\Vendor\Enums\VendorUserRole;
use App\Domain\Vendor\Models\Vendor;
use App\Domain\Vendor\Models\VendorUser;
use App\Support\Audit\Audit;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Numbering\DocumentNumberGenerator;
use App\Support\Numbering\DocumentType;
use App\Support\Settings\Settings;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use SensitiveParameter;

/** Pendaftaran mandiri dari halaman publik. Akun baru dapat dipakai setelah email diverifikasi. */
class RegisterVendor extends VendorAction
{
    public function __construct(private readonly Settings $settings, private readonly DocumentNumberGenerator $numbers) {}

    /** @param array<string, mixed> $data */
    public function execute(#[SensitiveParameter] array $data): VendorUser
    {
        if (! $this->settings->boolean('vendor.registration_open')) {
            throw new BusinessRuleException(__('Pendaftaran vendor sedang ditutup.'));
        }

        if (is_string($data['email'] ?? null)) {
            $data['email'] = Str::lower(trim($data['email']));
        }

        $validated = Validator::make($data, [
            'company_name' => ['required', 'string', 'max:255'],
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email:rfc', 'max:255', Rule::unique(VendorUser::class, 'email')],
            'password' => ['required', 'string', Password::defaults()],
        ], attributes: ['company_name' => __('Nama perusahaan'), 'name' => __('Nama Anda'), 'email' => __('Email'), 'password' => __('Kata sandi')])->validate();

        return $this->transact(null, function () use ($validated): VendorUser {
            $vendor = new Vendor(['name' => $validated['company_name'], 'email' => $validated['email']]);
            $vendor->forceFill(['status' => VendorStatus::Registered])->save();

            $account = new VendorUser(['name' => $validated['name'], 'email' => $validated['email'], 'password' => $validated['password']]);
            $account->forceFill(['vendor_id' => $vendor->id, 'role' => VendorUserRole::Owner])->save();

            $vendor->contacts()->create(['name' => $validated['name'], 'email' => $validated['email']]);

            Audit::record('vendor.registered', $vendor);
            $vendor->forceFill(['number' => $this->numbers->next(DocumentType::Vendor)])->save();

            return $account;
        });
    }
}
