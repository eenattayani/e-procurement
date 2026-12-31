<?php

namespace Database\Seeders;

use App\Domain\Administration\Models\User;
use App\Domain\Evaluation\Actions\DeclareConflict;
use App\Domain\Sourcing\Actions\AnswerQuestion;
use App\Domain\Sourcing\Actions\AskQuestion;
use App\Domain\Sourcing\Actions\CloseDuePackages;
use App\Domain\Sourcing\Actions\FailPackage;
use App\Domain\Sourcing\Actions\PublishPackage;
use App\Domain\Sourcing\Actions\ReissuePackage;
use App\Domain\Sourcing\Enums\SourcingStatus;
use App\Domain\Sourcing\Models\SourcingPackage;
use App\Domain\Tendering\Actions\AnnounceWinner;
use App\Domain\Tendering\Actions\CompleteTender;
use App\Domain\Tendering\Actions\ConfirmOpening;
use App\Domain\Tendering\Actions\LockTechnicalEvaluation;
use App\Domain\Tendering\Actions\PublishAddendum;
use App\Domain\Tendering\Actions\RecordAanwijzing;
use App\Domain\Tendering\Actions\RecordGuarantee;
use App\Domain\Tendering\Actions\RegisterParticipant;
use App\Domain\Tendering\Actions\SaveTender;
use App\Domain\Tendering\Actions\StartEvaluation;
use App\Domain\Tendering\Actions\SubmitObjection;
use Database\Seeders\Concerns\BuildsDocuments;
use Database\Seeders\Concerns\RunsSourcing;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Date;

/** Dipanggil DemoSeeder. Satu tender untuk setiap tahap, semuanya lewat Action yang sama dengan layar. */
class DemoTenderSeeder extends Seeder
{
    use BuildsDocuments, RunsSourcing;

    /** Vendor kedua menang dan vendor ketiga gugur teknis. */
    private const array SCORES = [['82', '80'], ['88', '86'], ['62', '60']];

    /** @param array<string, User> $users */
    public function run(array $users): void
    {
        $this->begin($users);

        try {
            $this->daysAgo(45);
            $this->budget = $this->budget($this->users['requester2'], 'OPS-INVESTASI', 'Investasi peralatan operasional', null, '3500000000');

            $this->completed();
            $this->failedAndReissued();
            $this->objection();
            $this->awaitingAward();
            $this->awaitingPrice();
            $this->justOpened();
            $this->waitingToOpen();
            $this->receivingBids();
        } finally {
            Date::setTestNow();
        }
    }

    /** Sampai selesai, dengan jaminan pelaksanaan. Kontraknya dibuat DemoFulfillmentSeeder. */
    private function completed(): void
    {
        $package = $this->decided('Laptop kantor wilayah barat', [['TI-001', '18']], [1, 2, 8], [['14300000'], ['13900000'], ['14100000']], daysAgo: 40);
        $this->daysAgo(26);
        app(AnnounceWinner::class)->execute($this->users['officer'], $package->refresh());
        Date::setTestNow($package->tender()->firstOrFail()->objection_ends_at?->addMinute());
        app(CompleteTender::class)->execute($this->users['officer'], $package->refresh());
        app(RecordGuarantee::class)->execute($this->users['officer'], $package->refresh(), [
            'type' => 'performance', 'vendor_id' => $this->vendor(2)->vendor_id, 'issuer' => 'Bank Contoh (fiktif)', 'number' => 'JP-CONTOH-001', 'amount' => '12510000',
            'valid_until' => $this->now->copy()->addMonths(6)->toDateString(), 'file' => DemoPdf::make('Jaminan pelaksanaan JP-CONTOH-001'),
        ]);
    }

    /** Tidak ada penawaran, dinyatakan gagal, lalu draft tender ulangnya menunggu jadwal baru. */
    private function failedAndReissued(): void
    {
        $package = $this->published('Meja rapat kantor cabang', [['FURN-004', '36']], [3], daysAgo: 25);
        $this->daysAgo(17);
        app(CloseDuePackages::class)->execute();
        app(FailPackage::class)->execute($this->users['officer'], $package->refresh(), SourcingStatus::Failed, 'Tidak ada penawaran yang masuk (contoh).');
        app(ReissuePackage::class)->execute($this->users['officer'], $package->refresh());
    }

    /** Masa sanggah berjalan dengan satu sanggahan yang belum dijawab. */
    private function objection(): void
    {
        $package = $this->decided('Laptop tim lapangan', [['TI-001', '16']], [1, 2, 5], [['14200000'], ['13800000'], ['13500000']], daysAgo: 20, overrides: ['objection_days' => 10]);
        $this->daysAgo(3);
        app(AnnounceWinner::class)->execute($this->users['officer'], $package->refresh());
        $this->daysAgo(1);
        app(SubmitObjection::class)->execute($this->vendor(5), $package->refresh(), [
            'content' => 'Kami keberatan atas nilai layanan purnajual karena bukti jaringan servis sudah dilampirkan (contoh).', 'file' => DemoPdf::make('Bukti pendukung sanggahan'),
        ]);
    }

    private function awaitingAward(): void
    {
        $package = $this->evaluated('Monitor pusat kendali', [['TI-002', '120']], [1, 2, 8], [['2050000'], ['1980000'], ['1950000']], daysAgo: 18);
        $this->daysAgo(2);
        $this->propose($package);
    }

    /** Evaluasi teknis terkunci dan satu panitia sudah mengonfirmasi. Tinggal committee2 untuk membuka sampul harga. */
    private function awaitingPrice(): void
    {
        $package = $this->scored('Switch jaringan seluruh cabang', [['TI-004', '55']], [1, 2, 5], [['4150000'], ['4020000'], ['3900000']], daysAgo: 14);
        $this->daysAgo(2);
        app(LockTechnicalEvaluation::class)->execute($this->users['officer'], $package->refresh());
        app(ConfirmOpening::class)->execute($this->users['committee1'], $package->refresh());
    }

    /** Satu sampul, berita acara pembukaan sudah ada, evaluasi belum dimulai. */
    private function justOpened(): void
    {
        $package = $this->opened('Sepatu keselamatan seluruh regu', [['APD-002', '600']], [4, 5, 6], [['378000'], ['369000'], ['372000']], daysAgo: 9, overrides: ['access' => 'limited', 'envelope_mode' => 'single']);
        app(RecordGuarantee::class)->execute($this->users['officer'], $package, [
            'type' => 'bid', 'vendor_id' => $this->vendor(4)->vendor_id, 'issuer' => 'Bank Contoh (fiktif)', 'number' => 'JN-CONTOH-001', 'amount' => '4500000', 'valid_until' => $this->now->copy()->addMonths(3)->toDateString(),
        ]);
    }

    /** Jadwal pembukaan sudah tiba. committee1 dan committee2 dapat langsung mencoba membukanya. */
    private function waitingToOpen(): void
    {
        $package = $this->published('Printer laser kantor cabang', [['TI-003', '60']], [1, 2, 8], daysAgo: 8);

        foreach ([1 => '3790000', 2 => '3650000', 8 => '3700000'] as $vendor => $price) {
            $this->bid($package, $vendor, [$price]);
        }

        Date::setTestNow($this->now);
        app(CloseDuePackages::class)->execute();
        $this->clear($package);
    }

    /** Tender aktif setelah aanwijzing dan addendum. vendor05 dan vendor08 belum mendaftar, vendor02 belum menawar. */
    private function receivingBids(): void
    {
        $package = $this->published('Laptop pembaruan tahunan', [['TI-001', '20']], [1, 2], daysAgo: 4, overrides: [
            'submission_deadline' => $this->now->copy()->addDays(10)->toIso8601String(), 'registration_deadline' => $this->now->copy()->addDays(6)->toIso8601String(),
            'opening_at' => $this->now->copy()->addDays(10)->addHour()->toIso8601String(), 'announcement_at' => $this->now->copy()->addDays(20)->toIso8601String(),
        ]);
        $question = app(AskQuestion::class)->execute($this->vendor(2), $package, 'Apakah garansi harus dari pabrikan?');
        app(AnswerQuestion::class)->execute($this->users['officer'], $question, ['published_question' => 'Apakah garansi harus dari pabrikan?', 'answer' => 'Ya, minimal tiga tahun.']);
        $this->daysAgo(2);
        app(RecordAanwijzing::class)->execute($this->users['committee1'], $package->refresh(), [
            'held_at' => Date::now()->toIso8601String(), 'place' => 'Ruang rapat utama (contoh)', 'summary' => 'Penjelasan spesifikasi, jadwal pengiriman bertahap, dan tata cara pengisian dua sampul (contoh).',
            'participant_ids' => [$this->participant($package, 1), $this->participant($package, 2)],
        ]);
        $this->daysAgo(1);
        app(PublishAddendum::class)->execute($this->users['officer'], $package->refresh(), ['title' => 'Kapasitas penyimpanan', 'content' => 'Kapasitas penyimpanan minimal menjadi 1 TB (contoh).', 'files' => [DemoPdf::make('Addendum 1 - spesifikasi laptop')]]);
        $this->bid($package->refresh(), 1, ['14400000']);
    }

    /**
     * Pendaftaran 3 hari, aanwijzing hari ke-2, batas penawaran hari ke-6, pembukaan satu jam setelahnya.
     *
     * @param  list<array{string, string}>  $items
     * @param  list<int>  $vendors  Nomor akun vendorNN yang mendaftar
     * @param  array<string, mixed>  $overrides
     */
    private function published(string $title, array $items, array $vendors, int $daysAgo, array $overrides = []): SourcingPackage
    {
        $this->daysAgo($daysAgo + 2);
        $requisition = $this->need($title, $items);
        $this->daysAgo($daysAgo);
        $at = fn (int $days, int $hours = 0): string => Date::now()->addDays($days)->addHours($hours)->toIso8601String();
        $isLimited = ($overrides['access'] ?? 'open') === 'limited';

        $package = app(SaveTender::class)->execute($this->users['officer'], [
            'title' => $title, 'description' => 'Barang baru, bergaransi, dan dikirim bertahap ke lokasi kerja (contoh).', 'access' => 'open', 'envelope_mode' => 'two', 'objection_days' => 3,
            'submission_deadline' => $at(6), 'registration_deadline' => $at(3), 'aanwijzing_at' => $at(2), 'aanwijzing_place' => 'Ruang rapat utama (contoh)', 'opening_at' => $at(6, 1), 'announcement_at' => $at(12),
            'evaluation_method' => 'weighted', 'technical_weight' => '60', 'technical_minimum' => '70', 'award_mode' => 'package', 'pr_item_ids' => $requisition->items()->pluck('id')->all(),
            'vendor_ids' => $isLimited ? array_map(fn (int $number): int => $this->vendor($number)->vendor_id, $vendors) : [],
            'evaluator_ids' => [$this->users['committee1']->id, $this->users['committee2']->id], 'chair_id' => $this->users['committee1']->id,
            'administrative_criteria' => [['name' => 'Surat penawaran ditandatangani']], 'technical_criteria' => [['name' => 'Kesesuaian spesifikasi', 'weight' => '60'], ['name' => 'Garansi dan layanan', 'weight' => '40']], ...$overrides,
        ]);
        app(PublishPackage::class)->execute($this->users['officer'], $package);

        foreach ($vendors as $vendor) {
            app(RegisterParticipant::class)->execute($this->vendor($vendor), $package->refresh());
        }

        return $package->refresh();
    }

    /**
     * @param  list<array{string, string}>  $items
     * @param  list<int>  $vendors
     * @param  list<list<string>>  $prices  Harga satuan per vendor
     * @param  array<string, mixed>  $overrides
     */
    private function opened(string $title, array $items, array $vendors, array $prices, int $daysAgo, array $overrides = []): SourcingPackage
    {
        $package = $this->published($title, $items, $vendors, $daysAgo, $overrides);

        foreach ($vendors as $index => $vendor) {
            $this->bid($package, $vendor, $prices[$index]);
        }

        Date::setTestNow($this->now->copy()->subDays($daysAgo - 6)->addHours(2));
        $this->clear($package);

        return $this->confirm($package);
    }

    /**
     * @param  list<array{string, string}>  $items
     * @param  list<int>  $vendors
     * @param  list<list<string>>  $prices
     * @param  array<string, mixed>  $overrides
     */
    private function scored(string $title, array $items, array $vendors, array $prices, int $daysAgo, array $overrides = []): SourcingPackage
    {
        $package = app(StartEvaluation::class)->execute($this->users['officer'], $this->opened($title, $items, $vendors, $prices, $daysAgo, $overrides));
        $this->score($package, 'committee1', self::SCORES);
        $this->score($package, 'committee2', self::SCORES);

        return $package->refresh();
    }

    /**
     * @param  list<array{string, string}>  $items
     * @param  list<int>  $vendors
     * @param  list<list<string>>  $prices
     * @param  array<string, mixed>  $overrides
     */
    private function evaluated(string $title, array $items, array $vendors, array $prices, int $daysAgo, array $overrides = []): SourcingPackage
    {
        $package = $this->scored($title, $items, $vendors, $prices, $daysAgo, $overrides);
        $this->daysAgo($daysAgo - 8);
        app(LockTechnicalEvaluation::class)->execute($this->users['officer'], $package);

        return $this->confirm($package);
    }

    /**
     * Pemenangnya sudah disetujui tetapi belum diumumkan.
     *
     * @param  list<array{string, string}>  $items
     * @param  list<int>  $vendors
     * @param  list<list<string>>  $prices
     * @param  array<string, mixed>  $overrides
     */
    private function decided(string $title, array $items, array $vendors, array $prices, int $daysAgo, array $overrides = []): SourcingPackage
    {
        $package = $this->evaluated($title, $items, $vendors, $prices, $daysAgo, $overrides);
        $this->daysAgo($daysAgo - 9);
        $this->propose($package);
        $this->approve($package->refresh(), ['manager', 'management']);

        return $package->refresh();
    }

    private function clear(SourcingPackage $package): void
    {
        foreach (['committee1', 'committee2'] as $member) {
            app(DeclareConflict::class)->execute($this->users[$member], $package->refresh(), ['has_conflict' => false, 'note' => null]);
        }
    }

    private function confirm(SourcingPackage $package): SourcingPackage
    {
        foreach (['committee1', 'committee2'] as $member) {
            app(ConfirmOpening::class)->execute($this->users[$member], $package->refresh());
        }

        return $package->refresh();
    }
}
