<?php

namespace App\Domain\Planning;

use App\Domain\Master\Models\Category;
use App\Domain\Planning\Models\ImportBatch;
use App\Domain\Planning\Models\ImportFailure;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Spreadsheets\XlsxFile;
use Illuminate\Support\Str;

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
        $rows = $this->xlsx->read($path, self::MAX_ROWS + 1);
        $header = $rows[array_key_first($rows) ?? 0] ?? [];
        $columns = self::columns();
        $normalize = fn (string $text): string => Str::lower(Str::squish($text));

        if (array_map($normalize, array_slice($header, 0, count($columns))) !== array_values(array_map($normalize, $columns))) {
            throw new BusinessRuleException(__('Judul kolom tidak sesuai template. Unduh template, lalu isi tanpa mengubah baris pertama.'));
        }

        // Bukan array_shift, karena indeksnya adalah nomor baris di Excel.
        unset($rows[array_key_first($rows)]);

        return array_map(
            fn (array $row): array => array_combine(array_keys($columns), array_slice(array_pad($row, count($columns), ''), 0, count($columns))),
            $rows,
        );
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
