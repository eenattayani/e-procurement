<?php

namespace App\Domain\Installation\Imports;

use App\Domain\Administration\Actions\SaveDivision;
use App\Domain\Administration\Actions\SaveUser;
use App\Domain\Administration\Models\Division;
use App\Domain\Administration\Models\Role;
use App\Domain\Administration\Models\User;
use Illuminate\Support\Str;

/** Pengguna baru menerima undangan untuk membuat kata sandinya sendiri. Berkas tidak pernah memuat kata sandi. */
class UserImporter extends Importer
{
    public function __construct(private readonly SaveUser $save, private readonly SaveDivision $saveDivision) {}

    public function columns(): array
    {
        return [
            'name' => new ImportColumn(__('Nama'), __('Nama lengkap.'), 'Budi Contoh', true),
            'email' => new ImportColumn(__('Email'), __('Dipakai untuk masuk dan menerima undangan. Harus berbeda untuk setiap orang.'), 'budi@perusahaan.example', true),
            'division' => new ImportColumn(__('Kode divisi'), __('Lihat lembar Referensi. Kosongkan bila tidak terikat divisi.'), 'OPS'),
            'roles' => new ImportColumn(__('Peran'), __('Lihat lembar Referensi. Pisahkan dengan titik koma bila lebih dari satu.'), 'Requester; Division Head', true),
            'is_head' => new ImportColumn(__('Kepala divisi (Ya/Tidak)'), __('Ya bila orang ini menyetujui PR divisinya.'), 'Ya'),
        ];
    }

    public function references(): array
    {
        return [
            __('Kode divisi') => array_values(Division::query()->where('is_active', true)->orderBy('code')->pluck('code')->all()),
            __('Peran') => array_values(Role::query()->orderBy('label')->pluck('label')->all()),
        ];
    }

    public function import(User $actor, array $row): void
    {
        $isHead = $this->yes('is_head', $row['is_head']);
        $division = $row['division'] === '' ? null : Division::query()->where(['code' => $this->code($row['division']), 'is_active' => true])->first()
            ?? $this->fail('division', __('Divisi :code tidak ditemukan atau nonaktif.', ['code' => $this->code($row['division'])]));

        if ($isHead && $division === null) {
            $this->fail('division', __('Kepala divisi wajib memiliki kode divisi.'));
        }

        if ($isHead && $division->head_user_id !== null) {
            $this->fail('is_head', __('Divisi :code sudah memiliki kepala. Ganti lewat menu Divisi.', ['code' => $division->code]));
        }

        $user = $this->save->execute($actor, [
            'name' => $row['name'], 'email' => $row['email'], 'division_id' => $division?->id, 'is_active' => true, 'roles' => $this->roles($row['roles']),
        ]);

        if ($isHead) {
            $this->saveDivision->execute($actor, [...$division->only(['code', 'name', 'is_active']), 'head_user_id' => $user->id], $division);
        }
    }

    /** @return list<string> */
    private function roles(string $value): array
    {
        $known = Role::query()->get(['name', 'label'])->flatMap(fn (Role $role): array => [Str::lower($role->label) => $role->name, $role->name => $role->name]);
        $labels = $this->split($value);

        if ($labels === []) {
            $this->fail('roles', __('Peran wajib diisi.'));
        }

        return array_map(fn (string $label): string => $known[Str::lower($label)] ?? $this->fail('roles', __('Peran ":role" tidak ditemukan.', ['role' => $label])), $labels);
    }
}
