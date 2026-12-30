<?php

namespace App\Domain\Vendor\Actions;

use App\Domain\Administration\Models\User;
use App\Domain\Vendor\Models\VendorDocumentType;
use App\Support\Actions\Action;
use App\Support\Exceptions\BusinessRuleException;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class SaveVendorDocumentType extends Action
{
    /** @param array<string, mixed> $data */
    public function execute(User $actor, array $data, ?VendorDocumentType $type = null): VendorDocumentType
    {
        $this->authorize($actor, $type ? 'update' : 'create', $type ?? VendorDocumentType::class);

        $validated = Validator::make($this->normalizeCode($data), [
            'code' => ['required', ...$this->codeRules(30), Rule::unique(VendorDocumentType::class, 'code')->ignore($type)],
            'name' => ['required', 'string', 'max:150'],
            'is_required' => ['required', 'boolean'],
            'has_expiry' => ['required', 'boolean'],
            'is_active' => ['required', 'boolean'],
        ], attributes: ['code' => __('Kode'), 'name' => __('Nama')])->validate();

        return $this->transact($actor, function () use ($type, $validated): VendorDocumentType {
            $type = $type === null ? new VendorDocumentType : VendorDocumentType::query()->lockForUpdate()->findOrFail($type->id);

            // Dokumen lama tanpa tanggal akan lolos dari pemeriksaan masa berlaku.
            if ($type->exists && $validated['has_expiry'] && ! $type->has_expiry && $type->documents()->whereNull('expires_at')->exists()) {
                throw new BusinessRuleException(__('Masa berlaku tidak dapat diwajibkan karena sudah ada dokumen tanpa tanggal berakhir. Nonaktifkan jenis ini lalu buat yang baru.'));
            }

            $type->fill($validated)->save();

            return $type;
        });
    }
}
