<?php

namespace App\Domain\Installation\Imports;

use App\Domain\Administration\Models\Division;
use App\Domain\Administration\Models\User;
use App\Domain\Budget\Actions\SaveBudget;
use App\Domain\Master\Models\Category;
use App\Support\Money\Money;

class BudgetImporter extends Importer
{
    public function __construct(private readonly SaveBudget $save) {}

    public function columns(): array
    {
        return [
            'fiscal_year' => new ImportColumn(__('Tahun anggaran'), __('Empat angka.'), '2027', true),
            'division' => new ImportColumn(__('Kode divisi'), __('Lihat lembar Referensi.'), 'OPS', true),
            'category' => new ImportColumn(__('Kode kategori'), __('Kosongkan bila berlaku untuk semua kategori.'), 'ATK'),
            'code' => new ImportColumn(__('Kode anggaran'), __('Harus berbeda dalam satu tahun.'), 'OPS-ATK', true),
            'name' => new ImportColumn(__('Nama anggaran'), __('Keterangan pos anggaran.'), 'ATK Operasional', true),
            'funding_source' => new ImportColumn(__('Sumber anggaran'), __('Misalnya Opex atau Capex.'), 'Opex', true),
            'allocated' => new ImportColumn(__('Alokasi (Rp)'), __('Termasuk pajak.'), '50000000', true),
        ];
    }

    public function references(): array
    {
        return [
            __('Kode divisi') => array_values(Division::query()->where('is_active', true)->orderBy('code')->pluck('code')->all()),
            __('Kode kategori') => array_values(Category::query()->where('is_active', true)->orderBy('code')->pluck('code')->all()),
        ];
    }

    public function import(User $actor, array $row): void
    {
        $division = Division::query()->where(['code' => $this->code($row['division']), 'is_active' => true])->first()
            ?? $this->fail('division', __('Divisi :code tidak ditemukan atau nonaktif.', ['code' => $this->code($row['division'])]));
        $category = $row['category'] === '' ? null : Category::query()->where(['code' => $this->code($row['category']), 'is_active' => true])->first()
            ?? $this->fail('category', __('Kategori :code tidak ditemukan atau nonaktif.', ['code' => $this->code($row['category'])]));

        $this->save->execute($actor, [
            'fiscal_year' => $row['fiscal_year'], 'division_id' => $division->id, 'category_id' => $category?->id, 'code' => $row['code'], 'name' => $row['name'],
            'funding_source' => $row['funding_source'], 'allocated' => Money::normalizeInput($row['allocated']), 'reason' => __('Impor alokasi awal'), 'is_active' => true,
        ]);
    }
}
