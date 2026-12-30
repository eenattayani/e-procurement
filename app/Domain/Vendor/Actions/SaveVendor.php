<?php

namespace App\Domain\Vendor\Actions;

use App\Domain\Administration\Models\User;
use App\Domain\Master\Models\Category;
use App\Domain\Vendor\Enums\VendorStatus;
use App\Domain\Vendor\Models\Vendor;
use App\Domain\Vendor\Models\VendorUser;
use App\Support\Audit\Audit;
use App\Support\CustomFields\SaveCustomFieldValues;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Numbering\DocumentNumberGenerator;
use App\Support\Numbering\DocumentType;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/** Dipakai petugas internal dan vendor untuk data yang sama. */
class SaveVendor extends VendorAction
{
    public function __construct(
        private readonly DocumentNumberGenerator $numbers,
        private readonly SaveCustomFieldValues $saveCustomFields,
    ) {}

    /** @param array<string, mixed> $data Kunci yang tidak dikirim tetap memakai nilai lama. */
    public function execute(User|VendorUser $actor, array $data, ?Vendor $vendor = null): Vendor
    {
        $this->authorize($actor, $vendor ? 'update' : 'create', $vendor ?? Vendor::class);

        foreach (['npwp', 'nib'] as $field) {
            if (is_string($data[$field] ?? null)) {
                $data[$field] = preg_replace('/[\s.\-]+/', '', $data[$field]);
            }
        }

        return $this->transact($actor, function () use ($actor, $data, $vendor): Vendor {
            $isNew = $vendor === null;
            $vendor = $isNew ? new Vendor : $this->lock($vendor);
            $current = $isNew ? [] : [
                ...$vendor->only($vendor->getFillable()),
                'categories' => $vendor->categories()->pluck('categories.id')->all(),
            ];

            if (! $isNew) {
                $this->ensureEditable($actor, $vendor);
            }

            $validated = $this->validate([...$current, ...$data], $vendor);
            $categories = $this->sorted($validated['categories'] ?? []);
            $oldCategories = $this->sorted($current['categories'] ?? []);

            $vendor->fill(collect($validated)->only($vendor->getFillable())->all());

            // Identitas hukum yang sudah diperiksa hanya diubah petugas, agar hasil verifikasi tetap berlaku.
            if ($actor instanceof VendorUser && ! $vendor->status->isDraft()
                && ($vendor->isDirty(['name', 'npwp', 'nib']) || $categories !== $oldCategories)) {
                throw new BusinessRuleException(__('Nama, NPWP, NIB, dan bidang usaha sudah diverifikasi. Hubungi tim pengadaan untuk mengubahnya.'));
            }

            if ($isNew) {
                $vendor->forceFill(['status' => VendorStatus::Registered]);
            }

            $vendor->save();

            if ($categories !== $oldCategories) {
                $vendor->categories()->sync($categories);
                Audit::record('vendor.categories_changed', $vendor, ['categories' => $this->names($oldCategories)], ['categories' => $this->names($categories)]);
            }

            if (is_array($data['custom_fields'] ?? null)) {
                $this->saveCustomFields->execute($actor, $vendor, $data['custom_fields']);
            }

            if ($isNew) {
                Audit::record('vendor.registered', $vendor);
                $vendor->forceFill(['number' => $this->numbers->next(DocumentType::Vendor)])->save();
            }

            return $vendor;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function validate(array $data, Vendor $vendor): array
    {
        // Pendaftaran boleh disimpan bertahap. Setelah diajukan, data tidak boleh dikosongkan.
        $presence = ! $vendor->exists || $vendor->status->isDraft() ? 'nullable' : 'required';

        return Validator::make($data, [
            'name' => ['required', 'string', 'max:255'],
            'npwp' => [$presence, 'regex:/^(\d{15}|\d{16})$/', Rule::unique(Vendor::class, 'npwp')->ignore($vendor)],
            'nib' => [$presence, 'digits:13', Rule::unique(Vendor::class, 'nib')->ignore($vendor)],
            'address' => [$presence, 'string', 'max:500'],
            'city' => [$presence, 'string', 'max:100'],
            'province' => [$presence, 'string', 'max:100'],
            'postal_code' => ['nullable', 'digits:5'],
            'phone' => [$presence, 'regex:/^[0-9+() \-]{6,30}$/'],
            'email' => [$presence, 'email:rfc', 'max:255'],
            'website' => ['nullable', 'url:http,https', 'max:255'],
            'categories' => [$presence, 'array'],
            'categories.*' => ['integer', Rule::exists('categories', 'id')],
        ], [
            'npwp.regex' => __('NPWP harus 15 atau 16 angka.'),
            'npwp.unique' => __('NPWP sudah terdaftar. Hubungi tim pengadaan bila ini perusahaan Anda.'),
            'nib.unique' => __('NIB sudah terdaftar. Hubungi tim pengadaan bila ini perusahaan Anda.'),
            'phone.regex' => __('Nomor telepon tidak valid.'),
        ], [
            'name' => __('Nama perusahaan'), 'npwp' => 'NPWP', 'nib' => 'NIB', 'address' => __('Alamat'), 'city' => __('Kota'),
            'province' => __('Provinsi'), 'postal_code' => __('Kode pos'), 'phone' => __('Telepon'), 'email' => __('Email perusahaan'),
            'website' => __('Situs web'), 'categories' => __('Bidang usaha'),
        ])->validate();
    }

    /**
     * @param  array<mixed>  $ids
     * @return list<int>
     */
    private function sorted(array $ids): array
    {
        $ids = array_values(array_unique(array_map(intval(...), $ids)));
        sort($ids);

        return $ids;
    }

    /** @param list<int> $ids */
    private function names(array $ids): string
    {
        return Category::query()->whereKey($ids)->orderBy('name')->pluck('name')->implode(', ');
    }
}
