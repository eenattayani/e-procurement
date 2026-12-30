<?php

namespace App\Domain\Vendor\Actions;

use App\Domain\Administration\Models\User;
use App\Domain\Vendor\Enums\ReviewStatus;
use App\Domain\Vendor\Enums\VendorStatus;
use App\Domain\Vendor\Models\Vendor;
use App\Domain\Vendor\Models\VendorBankAccount;
use App\Domain\Vendor\VendorNotifier;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Templates\TemplateCode;
use Illuminate\Support\Facades\Validator;

class ReviewVendorBankAccount extends VendorAction
{
    public function __construct(private readonly VendorNotifier $notifier) {}

    public function execute(User $actor, VendorBankAccount $account, bool $approve, ?string $note = null): VendorBankAccount
    {
        $this->authorize($actor, 'review', $account);

        Validator::make(['note' => $note], ['note' => [$approve ? 'nullable' : 'required', 'string', 'max:1000']], attributes: ['note' => __('Catatan')])->validate();

        return $this->transact($actor, function () use ($actor, $account, $approve, $note): VendorBankAccount {
            $vendor = $this->lock(Vendor::query()->findOrFail($account->vendor_id));
            $account = VendorBankAccount::query()->lockForUpdate()->findOrFail($account->id);

            if (! in_array($vendor->status, [VendorStatus::Verification, VendorStatus::Active, VendorStatus::Inactive], true)) {
                throw new BusinessRuleException(__('Rekening baru dapat diperiksa setelah pendaftaran diajukan.'));
            }

            if ($account->status !== ReviewStatus::Pending) {
                throw new BusinessRuleException(__('Rekening ini sudah diperiksa.'));
            }

            if ($approve) {
                $vendor->bankAccounts()->where('status', ReviewStatus::Verified)->get()
                    ->each(fn (VendorBankAccount $old) => $old->forceFill(['status' => ReviewStatus::Replaced])->save());
            }

            $account->forceFill([
                'status' => $approve ? ReviewStatus::Verified : ReviewStatus::Rejected,
                'verified_by' => $actor->id,
                'verified_at' => now(),
                'note' => $note,
            ])->save();

            if ($vendor->status !== VendorStatus::Verification) {
                $this->notifier->vendor($vendor, TemplateCode::VendorBankReviewed, [
                    'rekening' => $account->bank_name.' '.$account->maskedNumber(), 'hasil' => $account->status->label(), 'catatan' => $note ?? '-',
                ]);
            }

            return $account;
        });
    }
}
