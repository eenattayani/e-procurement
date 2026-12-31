<?php

namespace Database\Seeders;

use App\Domain\Administration\Models\User;
use App\Domain\Budget\Models\Budget;
use App\Domain\Ordering\Models\PurchaseOrder;
use App\Domain\Receiving\Actions\PostReceipt;
use Database\Seeders\Concerns\BuildsDocuments;
use Database\Seeders\Concerns\FulfillsOrders;
use Database\Seeders\Concerns\RunsQuotations;
use Database\Seeders\Concerns\RunsSourcing;
use Illuminate\Database\Seeder;

/**
 * Dipanggil DemoSeeder. Transaksi selesai dari 12 sampai 3 bulan yang lalu, sebagai isi dashboard, laporan, dan penilaian vendor.
 * Bulan-bulan terakhir diisi seeder lain. Setiap bulan memakai "sekarang" yang dimundurkan, lalu langkah yang sama dengan contoh lain.
 */
class DemoHistorySeeder extends Seeder
{
    use BuildsDocuments, FulfillsOrders, RunsQuotations, RunsSourcing;

    /**
     * Satu RFQ tiap bulan: pemohon, judul, barang, vendor undangan, harga per vendor, lalu keadaan pengirimannya.
     * Pemenangnya vendor kedua atau pertama, karena nilai teknisnya paling tinggi.
     */
    private const array QUOTATIONS = [
        ['requester', 'Laptop tim pengembang', [['TI-001', '6']], [1, 2, 8], [['14200000'], ['13750000'], ['14350000']], 'on_time'],
        ['requester2', 'Sepatu keselamatan tahunan', [['APD-002', '150']], [4, 5, 6], [['356000'], ['362000'], ['371000']], 'on_time'],
        ['requester', 'Monitor kerja jarak jauh', [['TI-002', '25']], [1, 2, 5], [['2020000'], ['1965000'], ['2050000']], 'late'],
        ['requester2', 'Helm dan masker regu baru', [['APD-001', '200'], ['APD-006', '180']], [4, 5, 6], [['81000', '118000'], ['83000', '121000'], ['84000', '119000']], 'rejected'],
        ['requester', 'Switch dan printer lantai 5', [['TI-004', '8'], ['TI-003', '6']], [2, 1, 8], [['3980000', '3600000'], ['4100000', '3720000'], ['4150000', '3700000']], 'on_time'],
        ['requester2', 'Kertas dan tinta semester berjalan', [['ATK-001', '400'], ['ATK-004', '120']], [1, 3, 6], [['51500', '89000'], ['53000', '91000'], ['54000', '92000']], 'on_time'],
        ['requester', 'Laptop pengganti divisi TI', [['TI-001', '10']], [2, 1, 8], [['13900000'], ['14100000'], ['14400000']], 'on_time'],
        ['requester2', 'Rompi dan sarung tangan lapangan', [['APD-003', '400'], ['APD-004', '600']], [4, 5, 6], [['42500', '16900'], ['43800', '17500'], ['44000', '17800']], 'late'],
        ['requester', 'Monitor ruang operasi jaringan', [['TI-002', '30']], [1, 2, 5], [['1990000'], ['1940000'], ['2060000']], 'on_time'],
        ['requester2', 'Kacamata dan helm cadangan', [['APD-005', '500'], ['APD-001', '150']], [5, 4, 6], [['35500', '80000'], ['36800', '82000'], ['37000', '83000']], 'on_time'],
    ];

    /** Dua pembelian langsung tiap bulan: pemohon, judul, barang, jumlah, vendor, harga, lalu keadaannya. */
    private const array PURCHASES = [
        [['requester2', 'Pembersihan kaca gedung awal tahun', 'JBERSIH-002', '1', 6, '7300000', 'on_time'], ['requester', 'Tetikus cadangan', 'TI-006', '40', 2, '155000', 'on_time']],
        [['requester2', 'Kursi ruang tamu', 'FURN-002', '5', 3, '1610000', 'late'], ['requester', 'Pemeliharaan jaringan kantor pusat', 'JTI-006', '35', 8, '215000', 'on_time']],
        [['requester2', 'Lampu LED gudang', 'LIST-001', '150', 5, '40500', 'on_time'], ['requester', 'Spidol ruang kelas pelatihan', 'ATK-006', '60', 1, '94000', 'on_time']],
        [['requester2', 'Tisu dan perlengkapan toilet', 'BERSIH-003', '150', 6, '46000', 'on_time'], ['requester', 'Kabel jaringan lantai 4', 'TI-005', '900', 5, '6200', 'late']],
        [['requester2', 'Pemeliharaan genset', 'JPELIHARA-002', '1', 7, '4650000', 'on_time'], ['requester', 'Monitor ruang rapat', 'TI-002', '4', 1, '2030000', 'on_time']],
        [['requester2', 'Lemari arsip gudang', 'FURN-003', '3', 3, '2390000', 'rejected'], ['requester', 'Dukungan teknis aplikasi', 'JTI-006', '38', 2, '218000', 'on_time']],
        [['requester2', 'Baterai UPS gardu', 'LIST-006', '25', 5, '276000', 'late'], ['requester', 'Buku agenda tim', 'ATK-005', '120', 1, '40500', 'on_time']],
        [['requester2', 'Pengendalian hama gudang', 'JBERSIH-003', '2', 6, '3100000', 'on_time'], ['requester', 'Printer ruang administrasi', 'TI-003', '2', 2, '3690000', 'on_time']],
        [['requester2', 'Rak dokumen cabang', 'FURN-005', '9', 3, '865000', 'on_time'], ['requester', 'Tetikus tim lapangan', 'TI-006', '45', 5, '158000', 'rejected']],
        [['requester2', 'Cairan pembersih triwulan', 'BERSIH-001', '400', 6, '17200', 'on_time'], ['requester', 'Pulpen dan alat tulis', 'ATK-002', '150', 3, '34500', 'late']],
    ];

    /** @param array<string, User> $users */
    public function run(array $users): void
    {
        $this->begin($users);
        $today = $this->now;

        try {
            foreach (self::QUOTATIONS as $index => $quotation) {
                $this->now = $today->copy()->subDays(345 - $index * 32);
                $this->needed = $this->now->copy()->addDays(45);

                foreach (self::PURCHASES[$index] as $number => $purchase) {
                    $this->direct($purchase, 34 - $number * 6);
                }

                $this->quotation($quotation);
            }
        } finally {
            $this->finish();
        }
    }

    /** @param array{string, string, list<array{string, string}>, list<int>, list<list<string>>, string} $data */
    private function quotation(array $data): void
    {
        [$this->requester, $title, $items, $vendors, $prices, $delivery] = $data;
        $this->prepareBudget($this->requester);
        $package = $this->opened($title, $items, $vendors, $prices, daysAgo: 28);
        $this->score($package, 'committee1', [['84', '82'], ['85', '84'], ['78', '80']]);
        $this->score($package, 'committee2', [['82', '80'], ['84', '82'], ['76', '78']]);
        [$award] = $this->award($package, 21);
        $this->daysAgo(18);
        $order = $this->acknowledge($this->approvedOrder($this->order($award), 17), 16);
        // Jadwal kirimnya 21 hari setelah "sekarang".
        $this->settle($order, $delivery === 'late' ? -28 : -15, $delivery === 'rejected');
    }

    /** @param array{string, string, string, string, int, string, string} $data */
    private function direct(array $data, int $daysAgo): void
    {
        [$requester, $title, $item, $quantity, $vendor, $price, $delivery] = $data;
        $this->prepareBudget($requester);
        $order = $this->purchase($title, $item, $quantity, $vendor, $price, $daysAgo, requester: $requester);
        // Jadwal kirimnya 10 hari setelah PR dibuat.
        $this->settle($order, $delivery === 'late' ? $daysAgo - 16 : $daysAgo - 9, $delivery === 'rejected', str_starts_with($item, 'J') ? 'service' : 'goods');
    }

    /** Diterima, ditagih, dan dilunasi. Barang yang ditolak diganti pada pengiriman kedua. */
    private function settle(PurchaseOrder $order, int $receivedDaysAgo, bool $isRejected, string $type = 'goods'): void
    {
        if ($isRejected) {
            $receipt = $this->draftReceipt($order, null, $receivedDaysAgo, type: $type);
            app(PostReceipt::class)->execute($this->users['warehouse'], $this->inspect($receipt, short: 1));
            $receivedDaysAgo -= 5;
            $this->receive($order->refresh(), null, $receivedDaysAgo, type: $type);
        } else {
            $this->receive($order, null, $receivedDaysAgo, type: $type);
        }

        $this->pay($this->approvedInvoice($order, null, $receivedDaysAgo - 3, withholding: $type === 'service'), $receivedDaysAgo - 24);
    }

    /** Anggaran mengikuti tahun kebutuhan, sehingga riwayat yang melintasi pergantian tahun memakai dua anggaran. */
    private function prepareBudget(string $requester): void
    {
        $code = $requester === 'requester' ? 'TI-BELANJA' : 'OPS-BELANJA';
        $this->budget = Budget::query()->where(['code' => $code, 'fiscal_year' => $this->needed->year])->first() ?? $this->createBudget($requester, $code);
    }

    private function createBudget(string $requester, string $code): Budget
    {
        $this->daysAgo(40);

        return $this->budget($this->users[$requester], $code, $requester === 'requester' ? 'Belanja perangkat dan layanan TI' : 'Belanja perlengkapan operasional', null, $requester === 'requester' ? '900000000' : '450000000');
    }
}
