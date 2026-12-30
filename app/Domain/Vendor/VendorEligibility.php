<?php

namespace App\Domain\Vendor;

use App\Domain\Vendor\Enums\ReviewStatus;
use App\Domain\Vendor\Enums\VendorStatus;
use App\Domain\Vendor\Models\Vendor;
use App\Domain\Vendor\Models\VendorDocument;
use App\Domain\Vendor\Models\VendorDocumentType;
use App\Support\Exceptions\BusinessRuleException;
use Illuminate\Database\Eloquent\Builder;

/** Satu-satunya penentu apakah vendor boleh diundang atau menerima PO baru (M05). */
class VendorEligibility
{
    /** @return list<string> Alasan vendor tidak layak. Kosong berarti layak. */
    public function reasons(Vendor $vendor): array
    {
        // Dibaca ulang agar keputusan tidak memakai status lama yang masih ada di memori.
        $status = Vendor::query()->whereKey($vendor->id)->firstOrFail()->status;
        $reasons = $status === VendorStatus::Active ? [] : [__('Status vendor :status.', ['status' => $status->label()])];

        return [...$reasons, ...$this->documentProblems($vendor)];
    }

    public function isEligible(Vendor $vendor): bool
    {
        return $this->reasons($vendor) === [];
    }

    public function ensureEligible(Vendor $vendor): void
    {
        $reasons = $this->reasons($vendor);

        if ($reasons !== []) {
            throw new BusinessRuleException(__('Vendor :name tidak dapat diundang atau menerima PO: :reasons', [
                'name' => $vendor->name, 'reasons' => implode(' ', $reasons),
            ]));
        }
    }

    /** @return list<string> Dokumen wajib yang belum sah atau sudah kedaluwarsa. */
    public function documentProblems(Vendor $vendor): array
    {
        $verified = $vendor->documents()->where('status', ReviewStatus::Verified)->get()->keyBy('type_id');
        $problems = [];

        foreach (VendorDocumentType::query()->mandatory()->get() as $type) {
            /** @var VendorDocument|null $document */
            $document = $verified->get($type->id);

            if ($document === null) {
                $problems[] = __('Dokumen wajib :type belum terverifikasi.', ['type' => $type->name]);
            } elseif ($document->isExpired()) {
                $problems[] = __('Dokumen wajib :type sudah kedaluwarsa.', ['type' => $type->name]);
            }
        }

        return $problems;
    }

    /**
     * Aturan yang sama untuk daftar pilihan vendor.
     *
     * @param  Builder<Vendor>  $query
     * @return Builder<Vendor>
     */
    public function apply(Builder $query): Builder
    {
        $query->where('status', VendorStatus::Active);

        foreach (VendorDocumentType::query()->mandatory()->pluck('id') as $typeId) {
            $query->whereHas('documents', fn (Builder $documents) => $documents->scopes(['valid'])->where('type_id', $typeId));
        }

        return $query;
    }
}
