<?php

namespace App\Domain\Installation\Imports;

use App\Domain\Administration\Models\User;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Menerjemahkan satu baris Excel menjadi panggilan Action yang sama dengan layar. */
abstract class Importer
{
    /** @return array<string, ImportColumn> Berindeks nama field, berurutan menurut kolom */
    abstract public function columns(): array;

    /**
     * Menyimpan satu baris. Penolakan berupa ValidationException atau BusinessRuleException dilaporkan sebagai baris gagal.
     *
     * @param  array<string, string>  $row
     */
    abstract public function import(User $actor, array $row): void;

    /** @return array<string, list<string>> Judul dan nilai yang dapat dipakai saat ini, untuk lembar referensi */
    public function references(): array
    {
        return [];
    }

    /** @return array<string, string> */
    final public function headers(): array
    {
        return array_map(fn (ImportColumn $column): string => $column->label, $this->columns());
    }

    protected function yes(string $field, string $value): bool
    {
        return match (Str::lower($value)) {
            'ya', 'y', '1' => true,
            '', 'tidak', 't', '0' => false,
            default => $this->fail($field, __('Kolom :column hanya boleh diisi Ya atau Tidak.', ['column' => $this->columns()[$field]->label])),
        };
    }

    protected function code(string $value): string
    {
        return Str::upper(trim($value));
    }

    /** @return list<string> Nilai yang dipisah koma atau titik koma */
    protected function split(string $value): array
    {
        return array_values(array_filter(array_map(trim(...), preg_split('/[,;]/', $value) ?: []), fn (string $part): bool => $part !== ''));
    }

    protected function blankToNull(string $value): ?string
    {
        return $value === '' ? null : $value;
    }

    protected function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
