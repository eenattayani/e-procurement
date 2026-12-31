<?php

namespace App\Domain\Installation\Imports;

use App\Domain\Administration\Models\User;
use App\Domain\Master\Actions\SaveCategory;
use App\Domain\Master\Actions\SaveItem;
use App\Domain\Master\Actions\SaveUnit;
use App\Domain\Master\Enums\ItemType;
use App\Domain\Master\Models\Category;
use App\Domain\Master\Models\Unit;
use App\Support\Money\Money;
use Illuminate\Support\Str;

/** Kategori dan satuan yang belum ada ikut dibuat bila namanya diisi, karena instalasi baru belum memiliki keduanya. */
class ItemImporter extends Importer
{
    public function __construct(private readonly SaveItem $save, private readonly SaveCategory $saveCategory, private readonly SaveUnit $saveUnit) {}

    public function columns(): array
    {
        return [
            'code' => new ImportColumn(__('Kode'), __('Harus berbeda untuk setiap barang atau jasa.'), 'ATK-001', true),
            'name' => new ImportColumn(__('Nama'), __('Nama barang atau jasa.'), 'Kertas A4 80 gram', true),
            'category' => new ImportColumn(__('Kode kategori'), __('Lihat lembar Referensi, atau tulis kode baru.'), 'ATK', true),
            'category_name' => new ImportColumn(__('Nama kategori baru'), __('Hanya untuk kategori yang belum ada.'), 'Alat tulis kantor'),
            'category_type' => new ImportColumn(__('Jenis kategori baru (Barang/Jasa)'), __('Hanya untuk kategori yang belum ada.'), 'Barang'),
            'unit' => new ImportColumn(__('Kode satuan'), __('Lihat lembar Referensi, atau tulis kode baru.'), 'RIM', true),
            'unit_name' => new ImportColumn(__('Nama satuan baru'), __('Hanya untuk satuan yang belum ada. Satuan baru tidak memakai angka desimal sampai diubah di menu Satuan.'), 'Rim'),
            'specification' => new ImportColumn(__('Spesifikasi'), __('Boleh kosong.'), '500 lembar per rim'),
            'reference_price' => new ImportColumn(__('Harga acuan (Rp)'), __('Sebelum pajak. Boleh kosong.'), '55000'),
        ];
    }

    public function references(): array
    {
        return [
            __('Kode kategori') => array_values(Category::query()->where('is_active', true)->orderBy('code')->pluck('code')->all()),
            __('Kode satuan') => array_values(Unit::query()->where('is_active', true)->orderBy('code')->pluck('code')->all()),
        ];
    }

    public function import(User $actor, array $row): void
    {
        $this->save->execute($actor, [
            'code' => $row['code'], 'name' => $row['name'], 'category_id' => $this->category($actor, $row)->id, 'unit_id' => $this->unit($actor, $row)->id,
            'specification' => $this->blankToNull($row['specification']), 'reference_price' => $this->blankToNull(Money::normalizeInput($row['reference_price'])), 'is_active' => true,
        ]);
    }

    /** @param array<string, string> $row */
    private function category(User $actor, array $row): Category
    {
        $code = $this->code($row['category']);

        if ($code === '') {
            $this->fail('category', __('Kode kategori wajib diisi.'));
        }

        $category = Category::query()->where('code', $code)->first();

        if ($category !== null) {
            return $category;
        }

        $type = match (Str::lower($row['category_type'])) {
            'barang' => ItemType::Goods,
            'jasa' => ItemType::Service,
            default => null,
        };

        if ($row['category_name'] === '' || $type === null) {
            $this->fail('category', __('Kategori :code belum ada. Isi nama dan jenisnya (Barang atau Jasa) untuk membuatnya.', ['code' => $code]));
        }

        return $this->saveCategory->execute($actor, ['code' => $code, 'name' => $row['category_name'], 'type' => $type->value, 'is_active' => true]);
    }

    /** @param array<string, string> $row */
    private function unit(User $actor, array $row): Unit
    {
        $code = $this->code($row['unit']);

        if ($code === '') {
            $this->fail('unit', __('Kode satuan wajib diisi.'));
        }

        return Unit::query()->where('code', $code)->first() ?? ($row['unit_name'] === ''
            ? $this->fail('unit', __('Satuan :code belum ada. Isi namanya untuk membuatnya.', ['code' => $code]))
            : $this->saveUnit->execute($actor, ['code' => $code, 'name' => $row['unit_name'], 'decimal_places' => 0, 'is_active' => true]));
    }
}
