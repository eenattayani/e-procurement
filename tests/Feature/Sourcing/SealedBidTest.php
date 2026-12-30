<?php

use App\Domain\Administration\Enums\RoleName;
use App\Domain\Sourcing\Actions\AttachPackageFile;
use App\Domain\Sourcing\Actions\ExtendDeadline;
use App\Domain\Sourcing\Actions\FailPackage;
use App\Domain\Sourcing\Actions\OpenBids;
use App\Domain\Sourcing\Actions\PublishPackage;
use App\Domain\Sourcing\Actions\SubmitBid;
use App\Domain\Sourcing\Actions\WithdrawBid;
use App\Domain\Sourcing\Enums\BidStatus;
use App\Domain\Sourcing\Enums\SourcingStatus;
use App\Domain\Sourcing\LatestOffers;
use App\Domain\Sourcing\Models\BidItemPrice;
use App\Domain\Sourcing\SealedBidReader;
use App\Domain\Sourcing\SealedBidWriter;
use App\Domain\Vendor\Enums\VendorStatus;
use App\Domain\Vendor\Models\VendorUser;
use App\Support\Audit\AuditEntry;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Files\PrivateFile;
use App\Support\Templates\TemplateCode;
use App\Support\Templates\TemplatedNotification;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\Market;

beforeEach(function () {
    Storage::fake('private');
    $this->market = new Market;
});

it('menyimpan penawaran tersegel dengan versi dan tanda terima', function () {
    Notification::fake();
    $package = $this->market->published();
    $first = $this->market->bid($package, 0, ['5123456', '2000000']);
    $second = $this->market->bid($package, 0, ['4987654', '1900000']);

    expect([$first->version, $second->version])->toBe([1, 2])
        ->and($first->refresh()->status)->toBe(BidStatus::Superseded)->and($second->status)->toBe(BidStatus::Submitted)
        ->and($package->currentRound()->sole()->submittedCount())->toBe(1)
        ->and($second->receipt_code)->toStartWith('TT-')->not->toBe($first->receipt_code)
        ->and(BidItemPrice::query()->count())->toBe(0);
    Notification::assertSentTo($this->market->vendors[0], TemplatedNotification::class, fn (TemplatedNotification $sent): bool => $sent->code === TemplateCode::BidReceived && $sent->data['kode'] === $second->receipt_code);
    Notification::assertNothingSentTo($this->market->office->officer);

    // Pengirim tetap dapat membaca isinya sendiri.
    expect(app(SealedBidReader::class)->forVendor($this->market->vendors[0], $second)['items'][0]['unit_price'])->toBe('4987654.00');
});

it('tidak membocorkan isi atau pengirim di tempat mana pun sebelum pembukaan', function () {
    $package = $this->market->published();
    $this->market->bid($package, 0, ['5123456', '2000000'], ['note' => 'Rahasia dagang', 'files' => [pdfUpload('Brosur Rahasia.pdf')]]);
    $vendorName = $this->market->vendors[0]->vendor->name;

    // Seluruh database, kecuali tabel milik vendor, tidak memuat harga, catatan, atau nama berkas.
    foreach (DB::select('SHOW TABLES') as $row) {
        $table = array_values((array) $row)[0];
        $content = json_encode(DB::table($table)->get(), JSON_UNESCAPED_SLASHES);
        expect($content)->not->toContain('5123456', 'Rahasia dagang', 'Brosur Rahasia');
    }

    // Audit tidak menyebut pengiriman maupun berkasnya.
    $entries = AuditEntry::query()->where('created_at', '>=', $package->published_at)->get();
    expect($entries->whereIn('subject_type', ['bid', 'private_file']))->toBeEmpty()
        ->and($entries->where('causer_type', 'vendor_user'))->toBeEmpty()
        ->and($entries->pluck('properties')->toJson())->not->toContain($vendorName);

    $file = PrivateFile::query()->where('collection', 'bid')->sole();
    expect($file->original_name)->toBe(SealedBidWriter::SEALED_NAME)->and(Storage::disk('private')->get($file->path))->not->toContain('%PDF');
});

it('menolak semua orang internal termasuk Super Admin sebelum pembukaan', function () {
    $package = $this->market->published();
    $bid = $this->market->bid($package, 0, ['5000000', '2000000'], ['files' => [pdfUpload()]]);
    $file = PrivateFile::query()->where('collection', 'bid')->sole();

    foreach ([superAdmin(), $this->market->office->officer, $this->market->office->manager, $this->market->evaluator, internalUser(RoleName::Auditor)] as $user) {
        expect($user->can('view', $bid))->toBeFalse()->and($user->can('download', $file))->toBeFalse();
        actingInAdmin($user);
        $this->get($file->url())->assertNotFound();
        expect(fn () => app(SealedBidReader::class)->file($user, $file->load('owner')))->toThrow(AuthorizationException::class);
    }

    expect(fn () => app(SealedBidReader::class)->opened($bid->envelopes()->sole()))->toThrow(AuthorizationException::class)
        ->and(app(LatestOffers::class)->prices($package))->toBe([])
        ->and(fn () => app(OpenBids::class)->execute($this->market->office->officer, $package))->toThrow(BusinessRuleException::class, 'baru dapat dibuka setelah');
});

it('hanya mengizinkan vendor pemilik mengunduh berkasnya, tanpa catatan audit sebelum dibuka', function () {
    $package = $this->market->published();
    $bid = $this->market->bid($package, 0, ['5000000', '2000000'], ['files' => [pdfUpload('penawaran.pdf')]]);
    $file = PrivateFile::query()->where('collection', 'bid')->sole();

    actingInVendor($this->market->vendors[1]);
    $this->get($file->url())->assertNotFound();
    expect($this->market->vendors[1]->can('view', $bid))->toBeFalse()
        ->and(fn () => app(SealedBidReader::class)->forVendor($this->market->vendors[1], $bid))->toThrow(AuthorizationException::class);

    auth('vendor')->logout();
    actingInVendor($this->market->vendors[0]);
    $response = $this->get($file->url())->assertOk()->assertDownload('penawaran.pdf');
    expect($response->streamedContent())->toStartWith('%PDF')->and(AuditEntry::query()->where('event', 'file.downloaded')->count())->toBe(0);
    auth('vendor')->logout();

    $this->market->open($package);
    actingInAdmin($this->market->office->officer);
    expect($file->refresh()->original_name)->toBe('penawaran.pdf')
        ->and($this->get($file->url())->assertOk()->streamedContent())->toStartWith('%PDF')
        ->and(AuditEntry::query()->where('event', 'file.downloaded')->count())->toBe(1);
});

it('menolak penawaran tepat pada batas waktu walau jadwal penutupan belum berjalan', function () {
    $package = $this->market->published();
    $this->travelTo($package->submission_deadline->subSecond());
    $this->market->bid($package, 0, ['5000000', '2000000']);

    $this->travelTo($package->submission_deadline);
    expect($package->refresh()->status)->toBe(SourcingStatus::Published)
        ->and(fn () => $this->market->bid($package, 0, ['4000000', '2000000']))->toThrow(BusinessRuleException::class, 'sudah lewat')
        ->and(fn () => $this->market->bid($package, 1, ['4000000', '2000000']))->toThrow(BusinessRuleException::class, 'sudah lewat')
        ->and(fn () => app(WithdrawBid::class)->execute($this->market->vendors[0], $package))->toThrow(BusinessRuleException::class);
});

it('membuka semua penawaran setelah batas waktu dan mencatat riwayat pengirimannya', function () {
    $package = $this->market->published();
    $this->market->bid($package, 0, ['5000000', '2000000']);
    $this->market->bid($package, 0, ['4900000', '2000000'], ['note' => 'Harga akhir']);
    $this->market->bid($package, 1, ['4500000', '1900000']);
    app(WithdrawBid::class)->execute($this->market->vendors[1], $package);
    expect($package->currentRound()->sole()->submittedCount())->toBe(1);

    $package = $this->market->open($package);
    $prices = app(LatestOffers::class)->prices($package);
    $participant = $this->market->participant($package, 0)->id;
    [$laptop, $printer] = $package->items()->pluck('id')->all();

    expect($package->status)->toBe(SourcingStatus::Evaluation)
        ->and(array_keys($prices))->toBe([$participant])
        ->and($prices[$participant][$laptop]->total)->toBe('49000000.00')->and($prices[$participant][$printer]->total)->toBe('8000000.00')
        ->and(AuditEntry::query()->where('event', 'sourcing.bid_recorded')->count())->toBe(3)
        ->and(fn () => app(OpenBids::class)->execute($this->market->office->officer, $package))->toThrow(BusinessRuleException::class, 'sudah dibuka')
        ->and(fn () => $this->market->bid($package, 2, ['1', '1']))->toThrow(BusinessRuleException::class);
});

it('tidak membuka RFQ tanpa penawaran', function () {
    $package = $this->market->published();
    expect(fn () => $this->market->open($package))->toThrow(BusinessRuleException::class, 'Tidak ada penawaran yang masuk');
});

it('memvalidasi isi penawaran', function (array $prices, array $overrides) {
    $package = $this->market->published();
    expect(fn () => $this->market->bid($package, 0, $prices, $overrides))->toThrow(ValidationException::class);
})->with([
    'item paket tidak diisi' => [['5000000', null], []],
    'harga nol' => [['0', '1000'], []],
    'harga pecahan sen' => [['1000.001', '1000'], []],
    'berlaku sampai kemarin' => [['1000', '1000'], ['valid_until' => '2020-01-01']],
    'waktu penyerahan kosong' => [['1000', '1000'], ['delivery_days' => null]],
]);

it('menolak diskon yang menghabiskan harga dan item asing', function () {
    $package = $this->market->published();
    $data = $this->market->bidData($package, ['1000', '1000']);
    $data['items'][0]['discount'] = '10000';
    $submit = fn (array $data) => fn () => app(SubmitBid::class)->execute($this->market->vendors[0], $package, $data);
    expect($submit($data))->toThrow(ValidationException::class);

    $data = $this->market->bidData($package, ['1000', '1000']);
    $data['items'][0]['id'] = 999999;
    expect($submit($data))->toThrow(BusinessRuleException::class, 'bukan bagian dari paket');
});

it('menolak vendor yang tidak diundang, nonaktif, atau paket draft', function () {
    $package = $this->market->published();
    $stranger = $this->market->vendor();
    $this->market->vendors[] = $stranger;
    expect(fn () => $this->market->bid($package, 3, ['1000', '1000']))->toThrow(AuthorizationException::class)
        ->and($stranger->can('view', $package))->toBeFalse();

    $this->market->vendors[2]->vendor->forceFill(['status' => VendorStatus::Blacklisted])->save();
    expect(fn () => $this->market->bid($package, 2, ['1000', '1000']))->toThrow(BusinessRuleException::class, 'tidak aktif');

    // Penolakan berlaku walau status lama masih tersimpan di memori.
    $draft = $this->market->draft(['vendor_ids' => [$this->market->vendors[0]->vendor_id]]);
    expect(fn () => $this->market->bid($draft, 0, ['1000', '1000']))->toThrow(AuthorizationException::class);
});

it('mempertahankan berkas pilihan saat mengganti penawaran', function () {
    $package = $this->market->published();
    $bid = $this->market->bid($package, 0, ['5000000', '2000000'], ['files' => [pdfUpload('a.pdf'), pdfUpload('b.pdf')]]);
    $files = app(SealedBidReader::class)->forVendor($this->market->vendors[0], $bid)['files'];
    $next = $this->market->bid($package, 0, ['4000000', '2000000'], ['keep_files' => [$files[1]['uuid']], 'files' => [pdfUpload('c.pdf')]]);
    expect(array_column(app(SealedBidReader::class)->forVendor($this->market->vendors[0], $next)['files'], 'name'))->toBe(['b.pdf', 'c.pdf']);

    // Berkas vendor lain tidak dapat ditarik masuk lewat tebakan UUID.
    $other = $this->market->bid($package, 1, ['4000000', '2000000'], ['keep_files' => [$files[0]['uuid']]]);
    expect(app(SealedBidReader::class)->forVendor($this->market->vendors[1], $other)['files'])->toBe([]);
});

it('tetap menyegel penawaran paket yang dibatalkan', function () {
    $package = $this->market->published();
    $bid = $this->market->bid($package, 0, ['5000000', '2000000']);
    app(FailPackage::class)->execute($this->market->office->officer, $package, SourcingStatus::Cancelled, 'Kebutuhan berubah');
    $this->travelTo($package->submission_deadline->addDay());
    expect($this->market->office->officer->can('view', $bid))->toBeFalse()
        ->and(fn () => app(OpenBids::class)->execute($this->market->office->officer, $package))->toThrow(BusinessRuleException::class);
});

it('menerima versi baru setelah perpanjangan', function () {
    $package = $this->market->published();
    $this->market->bid($package, 0, ['5000000', '2000000']);
    app(ExtendDeadline::class)->execute($this->market->office->officer, $package, ['deadline' => $package->submission_deadline->addDays(3)->toIso8601String(), 'reason' => 'Libur']);
    $this->travelTo($package->submission_deadline->addDay());
    expect($this->market->bid($package, 0, ['4000000', '2000000'])->version)->toBe(2);
});

it('memisahkan data RFQ antar vendor', function () {
    $package = $this->market->draft(['vendor_ids' => array_map(fn (VendorUser $account): int => $account->vendor_id, $this->market->vendors)]);
    app(AttachPackageFile::class)->execute($this->market->office->officer, $package, pdfUpload('kak.pdf'));
    $package = app(PublishPackage::class)->execute($this->market->office->officer, $package);
    $bid = $this->market->bid($package, 0, ['5000000', '2000000']);
    [$a, $b, $stranger] = [$this->market->vendors[0], $this->market->vendors[1], $this->market->vendor()];

    expect($b->can('view', $this->market->participant($package, 0)))->toBeFalse()
        ->and($a->can('view', $this->market->participant($package, 0)))->toBeTrue()
        ->and($b->can('view', $bid->round))->toBeFalse();

    $attachment = $package->attachments()->sole();
    expect($a->can('download', $attachment))->toBeTrue()->and($stranger->can('download', $attachment))->toBeFalse();
});
