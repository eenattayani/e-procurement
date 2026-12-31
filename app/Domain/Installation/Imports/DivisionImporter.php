<?php

namespace App\Domain\Installation\Imports;

use App\Domain\Administration\Actions\SaveDivision;
use App\Domain\Administration\Models\User;

class DivisionImporter extends Importer
{
    public function __construct(private readonly SaveDivision $save) {}

    public function columns(): array
    {
        return [
            'code' => new ImportColumn(__('Kode'), __('Huruf, angka, dan tanda hubung. Maksimal 20 karakter.'), 'OPS', true),
            'name' => new ImportColumn(__('Nama divisi'), __('Kepala divisi ditetapkan lewat impor pengguna atau menu Divisi.'), 'Operasional', true),
        ];
    }

    public function import(User $actor, array $row): void
    {
        $this->save->execute($actor, [...$row, 'is_active' => true]);
    }
}
