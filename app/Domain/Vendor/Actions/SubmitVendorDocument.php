<?php

namespace App\Domain\Vendor\Actions;

use App\Domain\Administration\Enums\Permission;
use App\Domain\Administration\Models\User;
use App\Domain\Vendor\Enums\ReviewStatus;
use App\Domain\Vendor\Models\Vendor;
use App\Domain\Vendor\Models\VendorDocument;
use App\Domain\Vendor\Models\VendorDocumentType;
use App\Domain\Vendor\Models\VendorUser;
use App\Domain\Vendor\VendorNotifier;
use App\Support\Files\StorePrivateFile;
use App\Support\Templates\TemplateCode;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/** Unggahan baru tidak menghapus dokumen sah yang lama sampai penggantinya diverifikasi. */
class SubmitVendorDocument extends VendorAction
{
    public function __construct(private readonly StorePrivateFile $storeFile, private readonly VendorNotifier $notifier) {}

    /** @param array<string, mixed> $data */
    public function execute(User|VendorUser $actor, Vendor $vendor, array $data): VendorDocument
    {
        $this->authorize($actor, 'update', $vendor);

        $type = VendorDocumentType::query()->where('is_active', true)->find($data['type_id'] ?? null);
        $today = VendorDocument::today();

        $validated = Validator::make($data, [
            'type_id' => ['required', 'integer', Rule::exists('vendor_document_types', 'id')->where('is_active', true)],
            'number' => ['required', 'string', 'max:100'],
            'issued_at' => ['nullable', 'date_format:Y-m-d', "before_or_equal:{$today}"],
            'expires_at' => $type?->has_expiry
                ? ['required', 'date_format:Y-m-d', "after_or_equal:{$today}"]
                : ['nullable', 'prohibited'],
            'file' => ['required', 'file'],
        ], attributes: [
            'type_id' => __('Jenis dokumen'), 'number' => __('Nomor dokumen'), 'issued_at' => __('Tanggal terbit'),
            'expires_at' => __('Berlaku sampai'), 'file' => __('Berkas'),
        ])->validate();

        return $this->transact($actor, function () use ($actor, $vendor, $type, $validated): VendorDocument {
            $vendor = $this->lock($vendor);
            $this->ensureEditable($actor, $vendor);

            $vendor->documents()->where(['type_id' => $validated['type_id'], 'status' => ReviewStatus::Pending])->get()
                ->each(fn (VendorDocument $old) => $old->forceFill(['status' => ReviewStatus::Replaced])->save());

            $document = $vendor->documents()->make(collect($validated)->except('file')->all());
            $document->forceFill(['status' => ReviewStatus::Pending]);
            $document->submittedBy()->associate($actor);
            $document->save();

            $this->storeFile->execute($actor, $validated['file'], 'vendor-documents', $document);

            // Pada pendaftaran, petugas cukup diberi tahu sekali saat seluruh berkas diajukan.
            if (! $vendor->status->isDraft()) {
                $this->notifier->staff(Permission::VendorsVerify, $vendor, TemplateCode::VendorDocumentSubmitted, ['jenis' => $type->name]);
            }

            return $document;
        });
    }
}
