<?php

namespace App\Domain\Vendor;

use App\Domain\Vendor\Enums\ReviewStatus;
use App\Domain\Vendor\Models\Vendor;
use App\Domain\Vendor\Models\VendorDocument;
use App\Domain\Vendor\Models\VendorDocumentType;
use App\Support\CustomFields\CustomFieldDefinition;
use App\Support\CustomFields\CustomFieldEntity;
use App\Support\CustomFields\CustomFieldType;

/** Kelengkapan pendaftaran vendor. Dipakai portal, layar internal, dan Action. */
class VendorReadiness
{
    public function __construct(private readonly VendorEligibility $eligibility) {}

    /** @return list<string> Yang harus dilengkapi sebelum pendaftaran dapat diajukan. */
    public function missingForSubmission(Vendor $vendor): array
    {
        $missing = $this->missingProfile($vendor);

        /** @var array<int, bool> $documents */
        $documents = $vendor->documents()->whereIn('status', [ReviewStatus::Pending, ReviewStatus::Verified])->get()
            ->reject(fn (VendorDocument $document): bool => $document->isExpired())
            ->mapWithKeys(fn (VendorDocument $document): array => [$document->type_id => true])
            ->all();

        foreach (VendorDocumentType::query()->mandatory()->get() as $type) {
            if (! isset($documents[$type->id])) {
                $missing[] = __('Dokumen :type', ['type' => $type->name]);
            }
        }

        if ($vendor->bankAccounts()->whereIn('status', [ReviewStatus::Pending, ReviewStatus::Verified])->doesntExist()) {
            $missing[] = __('Rekening bank');
        }

        return $missing;
    }

    /** @return list<string> Yang menghalangi pengaktifan. */
    public function missingForActivation(Vendor $vendor): array
    {
        $missing = [
            ...array_map(fn (string $item): string => __(':item belum diisi.', ['item' => $item]), $this->missingProfile($vendor)),
            ...$this->eligibility->documentProblems($vendor),
        ];

        if ($vendor->bankAccounts()->where('status', ReviewStatus::Verified)->doesntExist()) {
            $missing[] = __('Rekening bank belum diverifikasi Finance.');
        }

        return $missing;
    }

    /** @return list<string> */
    private function missingProfile(Vendor $vendor): array
    {
        $labels = [
            'npwp' => 'NPWP', 'nib' => 'NIB', 'address' => __('Alamat'), 'city' => __('Kota'),
            'province' => __('Provinsi'), 'phone' => __('Telepon'), 'email' => __('Email perusahaan'),
        ];
        $missing = [];

        foreach ($labels as $attribute => $label) {
            if (blank($vendor->getAttribute($attribute))) {
                $missing[] = $label;
            }
        }

        if ($vendor->categories()->doesntExist()) {
            $missing[] = __('Bidang usaha');
        }

        if ($vendor->contacts()->doesntExist()) {
            $missing[] = __('Kontak');
        }

        $values = $vendor->customFields();

        foreach (CustomFieldDefinition::query()->activeFor(CustomFieldEntity::Vendor)->where('is_required', true)->get() as $field) {
            $value = $values[$field->key] ?? null;

            if ($field->type === CustomFieldType::Checkbox ? $value !== true : blank($value)) {
                $missing[] = $field->label;
            }
        }

        return $missing;
    }
}
