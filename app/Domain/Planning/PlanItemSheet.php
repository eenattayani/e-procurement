<?php

namespace App\Domain\Planning;

use App\Domain\Master\Models\Category;
use App\Support\Imports\ImportBatch;
use App\Support\Imports\ImportFailure;
use App\Support\Spreadsheets\XlsxFile;

/** Susunan kolom Excel rencana. Dipakai template, impor, dan laporan baris gagal. */
class PlanItemSheet
{
    public const int MAX_ROWS = 2000;

    public function __construct(private readonly XlsxFile $xlsx) {}

    /** @return array<string, string> Nama field dan judul kolomnya */
    public static function columns(): array
    {
        return [
            'category' => __('Kode kategori'),
            'name' => __('Uraian'),
            'funding_source' => __('Sumber anggaran'),
            'estimated_amount' => __('Estimasi (Rp)'),
            'planned_month' => __('Bulan (1-12)'),
        ];
    }

    /** @return array<int, array<string, string>> Berindeks nomor baris di Excel */
    public function read(string $path): array
    {
        return $this->xlsx->readTable($path, self::columns(), self::MAX_ROWS);
    }

    public function template(): string
    {
        $example = Category::query()->where('is_active', true)->orderBy('code')->value('code');

        return $this->xlsx->write(array_values(self::columns()), $example === null ? [] : [[$example, __('Contoh: hapus baris ini'), 'Opex', 15000000, 1]]);
    }

    public function failures(ImportBatch $batch): string
    {
        $rows = $batch->failures()->get()->map(fn (ImportFailure $failure): array => [
            ...array_map(fn (string $field): string => $failure->payload[$field] ?? '', array_keys(self::columns())),
            $failure->row_number, implode(' ', $failure->errors),
        ]);

        return $this->xlsx->write([...array_values(self::columns()), __('Baris asal'), __('Alasan gagal')], $rows->all());
    }
}
