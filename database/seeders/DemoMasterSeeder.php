<?php

namespace Database\Seeders;

use App\Domain\Administration\Models\User;
use App\Domain\Installation\Actions\PreviewImport;
use App\Domain\Installation\Enums\ImportType;
use App\Domain\Master\Actions\SaveCategory;
use App\Domain\Master\Actions\SaveHoliday;
use App\Domain\Master\Actions\SaveItem;
use App\Domain\Master\Actions\SavePaymentTerm;
use App\Domain\Master\Actions\SaveTax;
use App\Domain\Master\Actions\SaveUnit;
use App\Domain\Vendor\Actions\SaveVendorDocumentType;
use App\Support\Spreadsheets\XlsxFile;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;

/** Dipanggil DemoSeeder. Tarif pajak dan harga hanya contoh. */
class DemoMasterSeeder extends Seeder
{
    /** Nama barang/jasa, satuan, dan harga acuan per kategori. */
    private const array CATALOG = [
        ['ATK', 'Alat tulis kantor', 'goods', [['Kertas A4 80 gsm', 'RIM', 55000], ['Pulpen biru', 'LSN', 36000], ['Map plastik', 'PCS', 3500], ['Tinta printer hitam', 'BTL', 95000], ['Buku agenda', 'PCS', 42000], ['Spidol papan tulis', 'LSN', 98000]]],
        ['TI', 'Perangkat TI', 'goods', [['Laptop kerja 14 inci', 'UNIT', 14500000], ['Monitor 24 inci', 'UNIT', 2100000], ['Printer laser', 'UNIT', 3850000], ['Switch jaringan 24 port', 'UNIT', 4200000], ['Kabel UTP Cat6', 'M', 6500], ['Tetikus nirkabel', 'PCS', 165000]]],
        ['FURN', 'Furnitur kantor', 'goods', [['Meja kerja 140 cm', 'UNIT', 1850000], ['Kursi kerja ergonomis', 'UNIT', 1650000], ['Lemari arsip besi', 'UNIT', 2450000], ['Meja rapat 8 orang', 'UNIT', 5900000], ['Rak dokumen', 'UNIT', 890000], ['Partisi ruang kerja', 'UNIT', 1250000]]],
        ['APD', 'Alat pelindung diri', 'goods', [['Helm keselamatan', 'PCS', 85000], ['Sepatu keselamatan', 'PSG', 385000], ['Rompi reflektif', 'PCS', 45000], ['Sarung tangan kerja', 'PSG', 18000], ['Kacamata pelindung', 'PCS', 38000], ['Masker respirator', 'PCS', 125000]]],
        ['LIST', 'Bahan listrik', 'goods', [['Lampu LED 18 watt', 'PCS', 42000], ['Kabel NYM 3x2,5', 'M', 19500], ['Stop kontak ganda', 'PCS', 35000], ['MCB 16 ampere', 'PCS', 62000], ['Panel listrik kecil', 'UNIT', 1450000], ['Baterai UPS 12 V', 'PCS', 285000]]],
        ['BERSIH', 'Perlengkapan kebersihan', 'goods', [['Cairan pembersih lantai', 'L', 18000], ['Sabun cuci tangan', 'L', 27500], ['Tisu gulung', 'PAK', 48000], ['Kantong sampah besar', 'PAK', 32000], ['Alat pel', 'PCS', 78000], ['Deterjen bubuk', 'KG', 24000]]],
        ['JBERSIH', 'Jasa kebersihan', 'service', [['Kebersihan gedung harian', 'BLN', 18500000], ['Pembersihan kaca gedung', 'PKT', 7500000], ['Pengendalian hama', 'PKT', 3200000], ['Cuci karpet', 'M2', 15000], ['Pengangkutan sampah', 'BLN', 2800000], ['Perawatan taman', 'BLN', 4500000]]],
        ['JPELIHARA', 'Jasa pemeliharaan', 'service', [['Servis AC', 'UNIT', 175000], ['Pemeliharaan genset', 'PKT', 4800000], ['Perbaikan atap', 'PKT', 12500000], ['Pemeliharaan lift', 'BLN', 6500000], ['Kalibrasi alat ukur', 'PCS', 450000], ['Pengecatan dinding', 'M2', 48000]]],
        ['JTI', 'Jasa teknologi informasi', 'service', [['Pemeliharaan jaringan', 'BLN', 9500000], ['Pengembangan aplikasi', 'OH', 1350000], ['Uji keamanan aplikasi', 'PKT', 45000000], ['Sewa server awan', 'BLN', 7200000], ['Pelatihan perangkat lunak', 'PKT', 11000000], ['Dukungan teknis', 'JAM', 225000]]],
        ['JPROF', 'Jasa profesional', 'service', [['Konsultan pajak', 'BLN', 8500000], ['Audit laporan keuangan', 'PKT', 85000000], ['Penilaian aset', 'PKT', 22000000], ['Penerjemah dokumen', 'HAL', 85000], ['Desain materi promosi', 'PKT', 6500000], ['Rekrutmen karyawan', 'OR', 3500000]]],
    ];

    private const array UNITS = [
        'PCS' => ['Buah', 0], 'UNIT' => ['Unit', 0], 'PSG' => ['Pasang', 0], 'LSN' => ['Lusin', 0], 'RIM' => ['Rim', 0], 'PAK' => ['Pak', 0], 'BTL' => ['Botol', 0],
        'M' => ['Meter', 2], 'M2' => ['Meter persegi', 2], 'KG' => ['Kilogram', 2], 'L' => ['Liter', 2],
        'BLN' => ['Bulan', 0], 'PKT' => ['Paket', 0], 'OH' => ['Orang hari', 1], 'JAM' => ['Jam', 1], 'HAL' => ['Halaman', 0], 'OR' => ['Orang', 0],
    ];

    public function run(User $admin): void
    {
        $units = [];

        foreach (self::UNITS as $code => [$name, $decimals]) {
            $units[$code] = app(SaveUnit::class)->execute($admin, ['code' => $code, 'name' => $name, 'decimal_places' => $decimals, 'is_active' => true]);
        }

        foreach (self::CATALOG as [$code, $name, $type, $items]) {
            $category = app(SaveCategory::class)->execute($admin, ['code' => $code, 'name' => $name, 'type' => $type, 'is_active' => true]);

            foreach ($items as $index => [$itemName, $unit, $price]) {
                app(SaveItem::class)->execute($admin, [
                    'code' => sprintf('%s-%03d', $code, $index + 1), 'name' => $itemName, 'category_id' => $category->id, 'unit_id' => $units[$unit]->id,
                    'reference_price' => (string) $price, 'is_active' => true,
                ]);
            }
        }

        $taxes = [
            ['PPN', 'PPN (contoh, konfirmasi Finance)', 'addition', '11', 1, 1, '2022-04-01', '2024-12-31'],
            ['PPN', 'PPN (contoh, konfirmasi Finance)', 'addition', '12', 11, 12, '2025-01-01', null],
            ['PPH23', 'PPh 23 jasa (contoh, konfirmasi Finance)', 'withholding', '2', 1, 1, '2022-01-01', null],
        ];

        foreach ($taxes as [$code, $name, $kind, $rate, $numerator, $denominator, $from, $until]) {
            app(SaveTax::class)->execute($admin, [
                'code' => $code, 'name' => $name, 'kind' => $kind, 'rate' => $rate, 'base_numerator' => $numerator, 'base_denominator' => $denominator,
                'valid_from' => $from, 'valid_until' => $until, 'is_active' => true,
            ]);
        }

        foreach (['TUNAI' => ['Tunai saat diterima', 0], 'NET14' => ['14 hari setelah invoice', 14], 'NET30' => ['30 hari setelah invoice', 30], 'NET45' => ['45 hari setelah invoice', 45]] as $code => [$name, $days]) {
            app(SavePaymentTerm::class)->execute($admin, ['code' => $code, 'name' => $name, 'due_days' => $days, 'is_active' => true]);
        }

        // Hanya hari libur bertanggal tetap. Hari libur lain mengikuti keputusan pemerintah.
        $year = now()->year;

        foreach ([$year, $year + 1] as $holidayYear) {
            foreach (['01-01' => 'Tahun Baru Masehi', '05-01' => 'Hari Buruh', '06-01' => 'Hari Lahir Pancasila', '08-17' => 'Hari Kemerdekaan', '12-25' => 'Hari Raya Natal'] as $date => $name) {
                app(SaveHoliday::class)->execute($admin, ['date' => "{$holidayYear}-{$date}", 'name' => $name]);
            }
        }

        foreach (['SBU' => ['Sertifikat Badan Usaha', true], 'ISO9001' => ['Sertifikat ISO 9001', false]] as $code => [$name, $required]) {
            app(SaveVendorDocumentType::class)->execute($admin, ['code' => $code, 'name' => $name, 'is_required' => $required, 'has_expiry' => true, 'is_active' => true]);
        }

        $this->importPreview($admin);
    }

    /** Impor yang menunggu konfirmasi, agar pratinjau dan laporan baris gagal dapat diperagakan. */
    private function importPreview(User $admin): void
    {
        $path = app(XlsxFile::class)->write(array_values(ImportType::Items->importer()->headers()), [
            ['ATK-101', 'Stapler besar', 'ATK', '', '', 'PCS', '', 'Isi staples 24/6', '65000'],
            ['ATK-102', 'Papan tulis kecil', 'ATK', '', '', 'PCS', '', '60 x 90 cm', '145000'],
            ['ATK-001', 'Kertas A4 70 gsm', 'ATK', '', '', 'RIM', '', '', '49000'],
            ['KTR-001', 'Dispenser air', 'PANTRI', '', '', 'UNIT', '', '', '1250000'],
        ]);

        try {
            app(PreviewImport::class)->execute($admin, ImportType::Items, new UploadedFile($path, 'barang-tambahan.xlsx', test: true));
        } finally {
            @unlink($path);
        }
    }
}
