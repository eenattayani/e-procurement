<?php

namespace App\Domain\Vendor\Actions;

use App\Domain\Administration\Enums\Permission;
use App\Domain\Administration\Models\User;
use App\Domain\Vendor\Enums\ReviewStatus;
use App\Domain\Vendor\Models\Vendor;
use App\Domain\Vendor\Models\VendorBankAccount;
use App\Domain\Vendor\Models\VendorUser;
use App\Domain\Vendor\VendorNotifier;
use App\Support\Files\StorePrivateFile;
use App\Support\Templates\TemplateCode;
use Illuminate\Support\Facades\Validator;
use SensitiveParameter;

/** Rekening tidak pernah diubah langsung. Setiap perubahan menjadi pengajuan baru untuk Finance (M05). */
class SubmitVendorBankAccount extends VendorAction
{
    public function __construct(private readonly StorePrivateFile $storeFile, private readonly VendorNotifier $notifier) {}

    /** @param array<string, mixed> $data */
    public function execute(User|VendorUser $actor, Vendor $vendor, #[SensitiveParameter] array $data): VendorBankAccount
    {
        $this->authorize($actor, 'update', $vendor);

        if (is_string($data['account_number'] ?? null)) {
            $data['account_number'] = preg_replace('/[\s.\-]+/', '', $data['account_number']);
        }

        $validated = Validator::make($data, [
            'bank_name' => ['required', 'string', 'max:100'],
            'branch' => ['nullable', 'string', 'max:100'],
            'account_number' => ['required', 'regex:/^\d{6,20}$/'],
            'account_holder' => ['required', 'string', 'max:150'],
            'file' => ['required', 'file'],
        ], ['account_number.regex' => __('Nomor rekening harus 6 sampai 20 angka.')], [
            'bank_name' => __('Nama bank'), 'branch' => __('Cabang'), 'account_number' => __('Nomor rekening'),
            'account_holder' => __('Nama pemilik rekening'), 'file' => __('Bukti rekening'),
        ])->validate();

        return $this->transact($actor, function () use ($actor, $vendor, $validated): VendorBankAccount {
            $vendor = $this->lock($vendor);
            $this->ensureEditable($actor, $vendor);

            $vendor->bankAccounts()->where('status', ReviewStatus::Pending)->get()
                ->each(fn (VendorBankAccount $old) => $old->forceFill(['status' => ReviewStatus::Replaced])->save());

            $account = $vendor->bankAccounts()->make(collect($validated)->except('file')->all());
            $account->forceFill(['status' => ReviewStatus::Pending, 'account_last_four' => substr($validated['account_number'], -4)]);
            $account->submittedBy()->associate($actor);
            $account->save();

            $this->storeFile->execute($actor, $validated['file'], 'vendor-bank-accounts', $account);

            if (! $vendor->status->isDraft()) {
                $this->notifier->staff(Permission::VendorsVerifyBank, $vendor, TemplateCode::VendorBankSubmitted);
                // Pengelola akun ikut diberi tahu agar perubahan oleh pihak yang tidak berhak cepat diketahui.
                $this->notifier->vendor($vendor, TemplateCode::VendorBankChangeRequested, ['rekening' => $account->bank_name.' '.$account->maskedNumber()]);
            }

            return $account;
        });
    }
}
