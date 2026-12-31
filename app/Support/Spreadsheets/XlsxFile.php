<?php

namespace App\Support\Spreadsheets;

use App\Support\Exceptions\BusinessRuleException;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Illuminate\Support\Str;
use InvalidArgumentException;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\FormulaCell;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Common\Exception\OpenSpoutException;
use OpenSpout\Reader\XLSX\Options;
use OpenSpout\Reader\XLSX\Reader;
use OpenSpout\Writer\XLSX\Writer;

/** Baca dan tulis .xlsx baris demi baris, agar berkas besar tidak memenuhi memori. */
class XlsxFile
{
    /**
     * Baris berisi dari lembar pertama. Semua sel menjadi teks, dan formula memakai hasil hitungnya.
     *
     * @return array<int, list<string>> Berindeks nomor baris di Excel
     */
    public function read(string $path, int $maxRows): array
    {
        $options = new Options;
        // Tanpa ini nomor baris pada laporan bergeser bila ada baris kosong.
        $options->SHOULD_PRESERVE_EMPTY_ROWS = true;
        $reader = new Reader($options);
        $rows = [];
        $scanned = 0;

        try {
            $reader->open($path);

            foreach ($reader->getSheetIterator() as $sheet) {
                foreach ($sheet->getRowIterator() as $row) {
                    $number = ++$scanned;
                    $values = array_values(array_map($this->cellText(...), $row->getCells()));

                    if (implode('', $values) !== '') {
                        $rows[$number] = $values;
                    }

                    // Baris kosong ikut dibatasi agar berkas rekayasa tidak menahan server.
                    if (count($rows) > $maxRows || $scanned > $maxRows * 5) {
                        throw new BusinessRuleException(__('Berkas terlalu besar. Maksimal :max baris.', ['max' => $maxRows - 1]));
                    }
                }

                break;
            }
        } catch (OpenSpoutException) {
            throw new BusinessRuleException(__('Berkas Excel tidak dapat dibaca. Simpan ulang sebagai .xlsx, lalu coba lagi.'));
        } finally {
            $reader->close();
        }

        return $rows;
    }

    /**
     * Isi lembar yang baris pertamanya adalah judul kolom template.
     *
     * @param  array<string, string>  $columns  Nama field dan judul kolomnya
     * @return array<int, array<string, string>> Berindeks nomor baris di Excel
     */
    public function readTable(string $path, array $columns, int $maxRows): array
    {
        $rows = $this->read($path, $maxRows + 1);
        $header = $rows[array_key_first($rows) ?? 0] ?? [];
        $normalize = fn (string $text): string => Str::lower(Str::squish($text));

        if (array_map($normalize, array_slice($header, 0, count($columns))) !== array_values(array_map($normalize, $columns))) {
            throw new BusinessRuleException(__('Judul kolom tidak sesuai template. Unduh template, lalu isi tanpa mengubah baris pertama.'));
        }

        // Bukan array_shift, karena indeksnya adalah nomor baris di Excel.
        unset($rows[array_key_first($rows)]);

        return array_filter(array_map(
            fn (array $row): array => array_combine(array_keys($columns), array_slice(array_pad($row, count($columns), ''), 0, count($columns))),
            $rows,
        ), fn (array $row): bool => implode('', $row) !== '');
    }

    /**
     * @param  list<string>  $headers
     * @param  iterable<list<string|int|Cell>>  $rows
     * @param  array<string, list<list<string|int|Cell>>>  $sheets  Lembar tambahan berindeks nama
     * @return string Lokasi berkas sementara. Pemanggil yang menghapusnya.
     */
    public function write(array $headers, iterable $rows, array $sheets = []): string
    {
        $path = tempnam(sys_get_temp_dir(), 'xlsx');
        $writer = new Writer;
        $writer->openToFile((string) $path);
        $writer->addRow(new Row(array_map(fn (string $header): Cell => new StringCell($header, null), $headers), (new Style)->setFontBold()));

        foreach ($rows as $row) {
            $writer->addRow($this->row($row));
        }

        foreach ($sheets as $name => $sheet) {
            $writer->addNewSheetAndMakeItCurrent()->setName($name);

            foreach ($sheet as $row) {
                $writer->addRow($this->row($row));
            }
        }

        $writer->close();

        return (string) $path;
    }

    /** Angka asli Excel agar dapat dijumlah. Nilainya hanya untuk ditampilkan dan tidak pernah dihitung ulang di aplikasi. */
    public static function number(string $value, string $format): Cell
    {
        if (! is_numeric($value)) {
            throw new InvalidArgumentException("Angka tidak valid: {$value}");
        }

        return Cell::fromValue($value + 0, (new Style)->setFormat($format));
    }

    /** Sel berformat teks, agar Excel tidak membuang angka nol di depan atau membulatkan nomor panjang seperti NPWP. */
    public static function text(string $value = ''): Cell
    {
        return new StringCell($value, (new Style)->setFormat('@'));
    }

    public static function date(string $value): Cell
    {
        return Cell::fromValue(new DateTimeImmutable($value, new DateTimeZone('UTC')), (new Style)->setFormat('dd/mm/yyyy'));
    }

    /** @param list<string|int|Cell> $row */
    private function row(array $row): Row
    {
        // Teks tidak pernah menjadi formula, sehingga isi berkas pengguna tidak dapat dijalankan Excel.
        return new Row(array_map(fn (string|int|Cell $value): Cell => match (true) {
            $value instanceof Cell => $value,
            is_int($value) => Cell::fromValue($value),
            default => new StringCell($value, null),
        }, $row));
    }

    private function cellText(Cell $cell): string
    {
        $value = $cell instanceof FormulaCell ? $cell->getComputedValue() ?? $cell->getValue() : $cell->getValue();

        return trim(match (true) {
            $value instanceof DateTimeInterface => $value->format('Y-m-d'),
            is_bool($value) => $value ? '1' : '0',
            // Excel hanya menyimpan 15 angka. Digit berikutnya sudah hilang, jadi ditulis seperti yang tampil di Excel agar ditolak validasi.
            ! is_string($value) && is_numeric($value) && abs($value) >= 1e15 => sprintf('%.14E', $value),
            is_int($value), is_string($value) => (string) $value,
            // Angka pecahan dari Excel ditulis sebagai desimal, bukan notasi ilmiah.
            is_numeric($value) => rtrim(rtrim(sprintf('%.4F', $value), '0'), '.'),
            default => '',
        });
    }
}
