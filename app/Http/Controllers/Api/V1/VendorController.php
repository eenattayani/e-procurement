<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Administration\Models\User;
use App\Domain\Integration\Enums\ApiScope;
use App\Domain\Vendor\Enums\VendorStatus;
use App\Domain\Vendor\Models\Vendor;
use App\Http\Api\Field;
use App\Http\Api\Filter;
use Illuminate\Database\Eloquent\Builder;

class VendorController extends ReadController
{
    public static function scope(): ApiScope
    {
        return ApiScope::VendorsRead;
    }

    public static function name(): string
    {
        return 'Vendor';
    }

    public static function label(): string
    {
        return __('Vendor');
    }

    public static function fields(): array
    {
        return [
            'id' => Field::integer('ID'),
            'number' => Field::text(__('Nomor vendor'), nullable: true),
            'name' => Field::text(__('Nama perusahaan')),
            'npwp' => Field::text('NPWP', nullable: true),
            'nib' => Field::text('NIB', nullable: true),
            'status' => Field::enum(VendorStatus::class, __('Status')),
            'is_avl' => Field::boolean(__('Masuk daftar vendor terverifikasi (AVL)')),
            'city' => Field::text(__('Kota'), nullable: true),
            'email' => Field::text(__('Email perusahaan'), nullable: true),
            'phone' => Field::text(__('Telepon'), nullable: true),
            'created_at' => Field::dateTime(__('Dibuat')),
            'updated_at' => Field::dateTime(__('Terakhir diubah')),
        ];
    }

    public static function detailFields(): array
    {
        return [
            'address' => Field::text(__('Alamat'), nullable: true),
            'province' => Field::text(__('Provinsi'), nullable: true),
            'postal_code' => Field::text(__('Kode pos'), nullable: true),
            'website' => Field::text(__('Situs web'), nullable: true),
            'activated_at' => Field::dateTime(__('Diaktifkan'), nullable: true),
            'categories' => Field::collection(__('Bidang usaha'), ['code' => Field::text(__('Kode kategori')), 'name' => Field::text(__('Nama kategori'))]),
            'contacts' => Field::collection(__('Kontak'), [
                'name' => Field::text(__('Nama')), 'position' => Field::text(__('Jabatan'), nullable: true), 'email' => Field::text('Email', nullable: true), 'phone' => Field::text(__('Telepon'), nullable: true),
            ]),
            'custom_fields' => Field::customFields(),
        ];
    }

    public static function filters(): array
    {
        return [
            'status' => Filter::enum(__('Status'), 'status', VendorStatus::class),
            'number' => Filter::exact(__('Nomor vendor'), 'number'),
            'npwp' => Filter::exact('NPWP', 'npwp'),
            'is_avl' => Filter::boolean(__('Masuk AVL'), 'is_avl'),
            'updated_since' => Filter::updatedSince(),
        ];
    }

    protected function query(User $user): Builder
    {
        return Vendor::query();
    }

    protected function detailRelations(): array
    {
        return ['categories', 'contacts'];
    }
}
