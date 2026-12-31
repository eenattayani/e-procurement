<?php

namespace App\Domain\Installation\Imports;

use App\Domain\Installation\Enums\ImportType;
use App\Support\Imports\ImportBatch;
use App\Support\Imports\ImportFailure;
use App\Support\Spreadsheets\XlsxFile;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/** Template, isi berkas, dan laporan baris gagal untuk impor data awal. */
class ImportSheet
{
    public function __construct(private readonly XlsxFile $xlsx) {}

    /** Lembar isian kosong berformat teks, ditambah petunjuk dan daftar kode yang berlaku. */
    public function template(ImportType $type): string
    {
        $importer = $type->importer();
        $columns = $importer->columns();
        $blank = array_fill(0, count($columns), XlsxFile::text());

        $guide = [[__('Kolom'), __('Wajib'), __('Penjelasan'), __('Contoh')]];

        foreach ($columns as $column) {
            $guide[] = [$column->label, $column->isRequired ? __('Ya') : __('Tidak'), $column->help, $column->example];
        }

        $sheets = [__('Petunjuk') => $guide];
        $references = $importer->references();

        if ($references !== []) {
            $length = max(array_map(count(...), $references));
            $sheets[__('Referensi')] = [
                array_keys($references),
                ...array_map(fn (int $index): array => array_values(array_map(fn (array $values): string => $values[$index] ?? '', $references)), $length === 0 ? [] : range(0, $length - 1)),
            ];
        }

        return $this->xlsx->write(array_values($importer->headers()), array_fill(0, $type->maxRows(), $blank), $sheets);
    }

    /** @return array<int, array<string, string>> Berindeks nomor baris di Excel */
    public function read(ImportType $type, string $path): array
    {
        return $this->xlsx->readTable($path, $type->importer()->headers(), $type->maxRows());
    }

    /** @return array<int, array<string, string>> */
    public function stored(ImportBatch $batch): array
    {
        $file = $batch->file;

        if ($file === null) {
            throw new RuntimeException("Berkas impor {$batch->id} tidak ditemukan.");
        }

        // Berkas disalin dulu karena disk privat dapat berada di penyimpanan jarak jauh.
        $path = (string) tempnam(sys_get_temp_dir(), 'imp');

        try {
            file_put_contents($path, Storage::disk($file->disk)->readStream($file->path) ?? throw new RuntimeException("Berkas impor {$batch->id} tidak dapat dibaca."));

            return $this->read(ImportType::from($batch->type), $path);
        } finally {
            @unlink($path);
        }
    }

    /** Kolomnya sama dengan template, sehingga dapat diperbaiki lalu diimpor lagi apa adanya. */
    public function failures(ImportBatch $batch): string
    {
        $headers = ImportType::from($batch->type)->importer()->headers();
        $rows = $batch->failures()->get()->map(fn (ImportFailure $failure): array => [
            ...array_map(fn (string $field) => XlsxFile::text($failure->payload[$field] ?? ''), array_keys($headers)),
            $failure->row_number, implode(' ', $failure->errors),
        ]);

        return $this->xlsx->write([...array_values($headers), __('Baris asal'), __('Alasan gagal')], $rows->all());
    }
}
