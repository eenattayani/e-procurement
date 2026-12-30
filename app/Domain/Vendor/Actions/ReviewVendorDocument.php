<?php

namespace App\Domain\Vendor\Actions;

use App\Domain\Administration\Models\User;
use App\Domain\Vendor\Enums\ReviewStatus;
use App\Domain\Vendor\Enums\VendorStatus;
use App\Domain\Vendor\Models\Vendor;
use App\Domain\Vendor\Models\VendorDocument;
use App\Domain\Vendor\VendorNotifier;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Templates\TemplateCode;
use Illuminate\Support\Facades\Validator;

class ReviewVendorDocument extends VendorAction
{
    public function __construct(private readonly VendorNotifier $notifier) {}

    public function execute(User $actor, VendorDocument $document, bool $approve, ?string $note = null): VendorDocument
    {
        $this->authorize($actor, 'review', $document);

        Validator::make(['note' => $note], ['note' => [$approve ? 'nullable' : 'required', 'string', 'max:1000']], attributes: ['note' => __('Catatan')])->validate();

        return $this->transact($actor, function () use ($actor, $document, $approve, $note): VendorDocument {
            $vendor = $this->lock(Vendor::query()->findOrFail($document->vendor_id));
            $document = VendorDocument::query()->with('type')->lockForUpdate()->findOrFail($document->id);

            $this->ensureReviewable($vendor);

            if ($document->status !== ReviewStatus::Pending) {
                throw new BusinessRuleException(__('Dokumen ini sudah diperiksa.'));
            }

            if ($approve && $document->isExpired()) {
                throw new BusinessRuleException(__('Dokumen sudah kedaluwarsa sehingga tidak dapat diverifikasi.'));
            }

            if ($approve) {
                $vendor->documents()->where(['type_id' => $document->type_id, 'status' => ReviewStatus::Verified])->get()
                    ->each(fn (VendorDocument $old) => $old->forceFill(['status' => ReviewStatus::Replaced])->save());
            }

            $document->forceFill([
                'status' => $approve ? ReviewStatus::Verified : ReviewStatus::Rejected,
                'verified_by' => $actor->id,
                'verified_at' => now(),
                'note' => $note,
            ])->save();

            if ($vendor->status !== VendorStatus::Verification) {
                $this->notifier->vendor($vendor, TemplateCode::VendorDocumentReviewed, [
                    'jenis' => $document->type->name, 'hasil' => $document->status->label(), 'catatan' => $note ?? '-',
                ]);
            }

            return $document;
        });
    }

    private function ensureReviewable(Vendor $vendor): void
    {
        if (! in_array($vendor->status, [VendorStatus::Verification, VendorStatus::Active, VendorStatus::Inactive], true)) {
            throw new BusinessRuleException(__('Dokumen baru dapat diperiksa setelah pendaftaran diajukan.'));
        }
    }
}
