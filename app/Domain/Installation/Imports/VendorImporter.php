<?php

namespace App\Domain\Installation\Imports;

use App\Domain\Administration\Models\User;
use App\Domain\Master\Models\Category;
use App\Domain\Vendor\Actions\SaveVendor;
use App\Domain\Vendor\Actions\SaveVendorContact;
use App\Domain\Vendor\Actions\SaveVendorUser;
use App\Domain\Vendor\Enums\VendorUserRole;

/** Vendor masuk sebagai pendaftar. Dokumen dan rekeningnya tetap diverifikasi sebelum vendor aktif. */
class VendorImporter extends Importer
{
    public function __construct(private readonly SaveVendor $save, private readonly SaveVendorContact $saveContact, private readonly SaveVendorUser $saveAccount) {}

    public function columns(): array
    {
        return [
            'name' => new ImportColumn(__('Nama perusahaan'), __('Sesuai akta.'), 'PT Contoh Pemasok', true),
            'npwp' => new ImportColumn('NPWP', __('15 atau 16 angka. Format sel harus Teks.'), '0012345678901234', true),
            'nib' => new ImportColumn('NIB', __('13 angka. Format sel harus Teks.'), '0123456789012'),
            'address' => new ImportColumn(__('Alamat'), __('Boleh dilengkapi kemudian.'), 'Jalan Contoh 1'),
            'city' => new ImportColumn(__('Kota'), __('Boleh dilengkapi kemudian.'), 'Bandung'),
            'province' => new ImportColumn(__('Provinsi'), __('Boleh dilengkapi kemudian.'), 'Jawa Barat'),
            'postal_code' => new ImportColumn(__('Kode pos'), __('5 angka.'), '40111'),
            'phone' => new ImportColumn(__('Telepon'), __('Boleh dilengkapi kemudian.'), '022-1234567'),
            'email' => new ImportColumn(__('Email perusahaan'), __('Boleh dilengkapi kemudian.'), 'kantor@pemasok.example'),
            'categories' => new ImportColumn(__('Kode bidang usaha'), __('Lihat lembar Referensi. Pisahkan dengan titik koma bila lebih dari satu.'), 'ATK; TI'),
            'contact_name' => new ImportColumn(__('Nama kontak'), __('Bila diisi, telepon atau email kontak wajib diisi.'), 'Rina Contoh'),
            'contact_phone' => new ImportColumn(__('Telepon kontak'), '', '0811-222-333'),
            'contact_email' => new ImportColumn(__('Email kontak'), '', 'rina@pemasok.example'),
            'account_name' => new ImportColumn(__('Nama akun portal'), __('Bila nama dan email akun diisi, undangan portal dikirim ke email itu saat impor dijalankan.'), 'Rina Contoh'),
            'account_email' => new ImportColumn(__('Email akun portal'), __('Harus berbeda untuk setiap akun.'), 'rina@pemasok.example'),
        ];
    }

    public function references(): array
    {
        return [__('Kode bidang usaha') => array_values(Category::query()->where('is_active', true)->orderBy('code')->pluck('code')->all())];
    }

    public function import(User $actor, array $row): void
    {
        // Tanpa NPWP, mengimpor berkas yang sama dua kali akan menggandakan vendor.
        match (true) {
            $row['npwp'] === '' => $this->fail('npwp', __('NPWP wajib diisi.')),
            str_contains($row['npwp'].$row['nib'], 'E+') => $this->fail('npwp', __('NPWP atau NIB tersimpan sebagai angka, sehingga digitnya hilang. Ubah format kolomnya menjadi Teks, lalu ketik ulang.')),
            default => null,
        };

        $profile = array_map($this->blankToNull(...), array_intersect_key($row, array_flip(['name', 'npwp', 'nib', 'address', 'city', 'province', 'postal_code', 'phone', 'email'])));
        $vendor = $this->save->execute($actor, [...$profile, 'categories' => $this->categories($row['categories'])]);

        if ($row['contact_name'].$row['contact_phone'].$row['contact_email'] !== '') {
            $this->saveContact->execute($actor, $vendor, [
                'name' => $row['contact_name'], 'phone' => $this->blankToNull($row['contact_phone']), 'email' => $this->blankToNull($row['contact_email']),
            ]);
        }

        if ($row['account_name'].$row['account_email'] !== '') {
            $this->saveAccount->execute($actor, $vendor, ['name' => $row['account_name'], 'email' => $row['account_email'], 'role' => VendorUserRole::Owner->value, 'is_active' => true]);
        }
    }

    /** @return list<int> */
    private function categories(string $value): array
    {
        $codes = array_map($this->code(...), $this->split($value));
        $known = Category::query()->where('is_active', true)->whereIn('code', $codes)->pluck('id', 'code');

        return array_map(fn (string $code): int => $known[$code] ?? $this->fail('categories', __('Kategori :code tidak ditemukan atau nonaktif.', ['code' => $code])), $codes);
    }
}
