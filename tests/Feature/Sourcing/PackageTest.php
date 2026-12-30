<?php

use App\Domain\Administration\Enums\RoleName;
use App\Domain\Master\Actions\SaveItem;
use App\Domain\Master\Models\Category;
use App\Domain\Requisition\Enums\RequisitionStatus;
use App\Domain\Sourcing\Actions\AttachPackageFile;
use App\Domain\Sourcing\Actions\CloseDuePackages;
use App\Domain\Sourcing\Actions\ExtendDeadline;
use App\Domain\Sourcing\Actions\FailPackage;
use App\Domain\Sourcing\Actions\PublishPackage;
use App\Domain\Sourcing\Actions\ReissuePackage;
use App\Domain\Sourcing\Actions\SavePackage;
use App\Domain\Sourcing\Enums\SourcingStatus;
use App\Domain\Sourcing\Models\SourcingPackage;
use App\Domain\Sourcing\VendorInvitation;
use App\Domain\Vendor\Enums\VendorStatus;
use App\Domain\Vendor\Models\Vendor;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Settings\UpdateSettings;
use App\Support\Templates\TemplateCode;
use App\Support\Templates\TemplatedNotification;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Tests\Market;

beforeEach(function () {
    $this->market = new Market;
});

it('membuat RFQ dari beberapa PR dan menggabungkan barang katalog yang sama', function () {
    $market = $this->market;
    $item = app(SaveItem::class)->execute(superAdmin(), ['code' => 'LPT', 'name' => 'Laptop', 'category_id' => $market->category->id, 'unit_id' => $market->office->unit()->id, 'is_active' => true]);
    $line = fn (string $quantity): array => $market->office->line($market->budget, '15000000', ['category_id' => $market->category->id, 'item_id' => $item->id, 'quantity' => $quantity]);
    $first = $market->office->approvedLines($market->budget, [$line('2'), $market->office->line($market->budget, '1000000', ['category_id' => $market->category->id, 'description' => 'Tas'])]);
    $second = $market->office->approvedLines($market->budget, [$line('3')]);

    $package = $market->draft(['pr_item_ids' => [...$first->items()->pluck('id'), ...$second->items()->pluck('id')]]);

    expect($package->number)->toStartWith('RFQ/')->and($package->status)->toBe(SourcingStatus::Draft)
        ->and($package->items()->pluck('quantity')->all())->toBe(['5.0000', '1.0000'])
        ->and($package->sources()->count())->toBe(3)
        ->and($first->refresh()->status)->toBe(RequisitionStatus::InSourcing)
        ->and($second->refresh()->status)->toBe(RequisitionStatus::InSourcing)
        ->and($first->items()->pluck('sourced_quantity')->all())->toBe(['2.0000', '1.0000']);

    // Satu jumlah tidak boleh berada di dua paket.
    expect(fn () => $market->draft(['pr_item_ids' => $second->items()->pluck('id')->all()]))->toThrow(BusinessRuleException::class, 'sudah masuk paket lain');
});

it('mengembalikan item PR yang dikeluarkan dari draft', function () {
    $requisition = $this->market->requisition();
    [$laptop, $printer] = $requisition->items()->pluck('id')->all();
    $package = $this->market->draft([], $requisition);
    $number = $package->number;

    $participants = $package->participants()->pluck('id')->all();
    $vendors = array_map(fn ($account) => $account->vendor_id, array_slice($this->market->vendors, 0, 2));
    app(SavePackage::class)->execute($this->market->office->officer, $this->market->packageData(['pr_item_ids' => [$laptop], 'vendor_ids' => $vendors, 'lock_version' => $package->lock_version]), $package);
    expect($package->participants()->pluck('id')->all())->toBe(array_slice($participants, 0, 2));
    expect($requisition->items()->pluck('sourced_quantity', 'id')->all())->toBe([$laptop => '10.0000', $printer => '0.0000'])
        ->and($package->refresh()->number)->toBe($number)
        ->and(fn () => app(SavePackage::class)->execute($this->market->office->officer, $this->market->packageData(['pr_item_ids' => [$laptop], 'lock_version' => 1]), $package))->toThrow(BusinessRuleException::class, 'jendela lain');
});

it('menolak PR yang belum disetujui atau bukan metode RFQ', function () {
    $market = $this->market;
    $submitted = $market->office->submitted($market->budget, '20000000');
    $direct = $market->office->approved($market->budget, '5000000');

    expect(fn () => $market->draft([], $submitted))->toThrow(BusinessRuleException::class, 'tidak dapat diadakan')
        ->and(fn () => $market->draft([], $direct))->toThrow(BusinessRuleException::class, 'bukan RFQ');
});

it('hanya mengundang vendor layak dengan kategori yang sesuai', function () {
    $market = $this->market;
    [$inactive, $expired] = [$market->vendor(), $market->vendor()];
    $other = $market->vendor(Category::factory()->create());
    $inactive->vendor->forceFill(['status' => VendorStatus::Blacklisted])->save();
    $expired->vendor->documents()->first()->forceFill(['expires_at' => now()->subDay()->toDateString()])->save();

    foreach (['Status vendor' => $inactive, 'kedaluwarsa' => $expired, 'Bidang usaha' => $other] as $message => $account) {
        expect(fn () => $market->draft(['vendor_ids' => [$account->vendor_id]]))->toThrow(BusinessRuleException::class, $message);
    }

    $candidates = app(VendorInvitation::class)->candidates([$market->category->id])->pluck('id')->all();
    expect($candidates)->toEqualCanonicalizing(array_map(fn ($account) => $account->vendor_id, $market->vendors));

    // Vendor kategori induk melayani kategori turunannya.
    $child = Category::factory()->create(['parent_id' => $market->category->id]);
    expect(app(VendorInvitation::class)->candidates([$child->id])->count())->toBe(3);
});

it('memeriksa kelengkapan sebelum publikasi', function (array $overrides, string $message) {
    if (isset($overrides['vendors'])) {
        $overrides = ['vendor_ids' => array_slice(array_map(fn ($account) => $account->vendor_id, $this->market->vendors), 0, $overrides['vendors'])];
    }

    $package = $this->market->draft($overrides);
    expect(fn () => app(PublishPackage::class)->execute($this->market->office->officer, $package))->toThrow(BusinessRuleException::class, $message);
})->with([
    'vendor kurang dari minimal' => [['vendors' => 2], 'Undang minimal 3 vendor'],
    'bobot kriteria bukan 100%' => [['technical_criteria' => [['name' => 'Spesifikasi', 'weight' => '60'], ['name' => 'Layanan', 'weight' => '30']]], 'harus 100%. Saat ini 90%'],
    'tanpa kriteria teknis' => [['technical_criteria' => []], 'Tambahkan kriteria teknis'],
    'tanpa evaluator' => [['evaluator_ids' => []], 'minimal satu evaluator'],
    'tanpa batas waktu' => [['submission_deadline' => null], 'Isi batas waktu'],
    'batas waktu lewat' => [['submission_deadline' => '2020-01-01T00:00:00Z'], 'sudah lewat'],
]);

it('mengikuti minimal vendor dari pengaturan', function () {
    app(UpdateSettings::class)->execute(superAdmin(), ['sourcing.min_invited_vendors' => 1]);
    $package = $this->market->published(['vendor_ids' => [$this->market->vendors[0]->vendor_id]]);
    expect($package->status)->toBe(SourcingStatus::Published);
});

it('memberi tahu vendor dan evaluator saat publikasi, lalu mengunci isinya', function () {
    Notification::fake();
    $package = $this->market->published();

    foreach ($this->market->vendors as $account) {
        Notification::assertSentTo($account, TemplatedNotification::class, fn (TemplatedNotification $sent): bool => $sent->code === TemplateCode::RfqInvited);
    }

    Notification::assertSentTo($this->market->evaluator, TemplatedNotification::class, fn (TemplatedNotification $sent): bool => $sent->code === TemplateCode::EvaluatorAssigned);
    $officer = $this->market->office->officer;
    expect(fn () => app(SavePackage::class)->execute($officer, $this->market->packageData(['pr_item_ids' => [1]]), $package))->toThrow(AuthorizationException::class)
        ->and(fn () => app(AttachPackageFile::class)->execute($officer, $package, pdfUpload()))->toThrow(AuthorizationException::class);
});

it('memperpanjang batas waktu dengan alasan dan memberi tahu peserta', function () {
    $package = $this->market->published();
    $officer = $this->market->office->officer;
    $later = $package->submission_deadline->addDays(2);
    Notification::fake();

    expect(fn () => app(ExtendDeadline::class)->execute($officer, $package, ['deadline' => $later->toIso8601String(), 'reason' => '']))->toThrow(ValidationException::class);
    expect(fn () => app(ExtendDeadline::class)->execute($officer, $package, ['deadline' => $package->submission_deadline->subDay()->toIso8601String(), 'reason' => 'x']))->toThrow(BusinessRuleException::class);

    app(ExtendDeadline::class)->execute($officer, $package, ['deadline' => $later->toIso8601String(), 'reason' => 'Permintaan peserta']);
    expect($package->refresh()->submission_deadline->equalTo($later))->toBeTrue()
        ->and($package->currentRound()->sole()->deadline->equalTo($later))->toBeTrue()
        ->and($package->extensions()->count())->toBe(1);
    Notification::assertSentTo($this->market->vendors[0], TemplatedNotification::class, fn (TemplatedNotification $sent): bool => $sent->code === TemplateCode::RfqExtended && $sent->data['alasan'] === 'Permintaan peserta');

    $this->travelTo($later->addSecond());
    expect(fn () => app(ExtendDeadline::class)->execute($officer, $package, ['deadline' => now()->addDay()->toIso8601String(), 'reason' => 'Terlambat']))->toThrow(BusinessRuleException::class);
});

it('menutup paket lewat jadwal tanpa menyebut pengirimnya', function () {
    $package = $this->market->published();
    $this->market->bid($package, 0, ['5000000', '2000000']);
    expect(app(CloseDuePackages::class)->execute())->toBe(0);

    Notification::fake();
    $this->travelTo($package->submission_deadline);
    $this->artisan('sourcing:close-due')->assertSuccessful();
    expect($package->refresh()->status)->toBe(SourcingStatus::Closed);
    Notification::assertSentTo($this->market->office->officer, TemplatedNotification::class, fn (TemplatedNotification $sent): bool => $sent->code === TemplateCode::RfqClosed
        && $sent->data['jumlah'] === '1' && ! str_contains(json_encode($sent->data), $this->market->vendors[0]->vendor->name));
});

it('mengembalikan jumlah PR saat RFQ gagal lalu mengulanginya sebagai paket baru', function () {
    $requisition = $this->market->requisition();
    $package = $this->market->published([], $requisition);
    $officer = $this->market->office->officer;

    expect(fn () => app(FailPackage::class)->execute($officer, $package, SourcingStatus::Failed, 'Kurang'))->toThrow(BusinessRuleException::class)
        ->and(fn () => app(ReissuePackage::class)->execute($officer, $package))->toThrow(BusinessRuleException::class);

    $this->travelTo($package->submission_deadline->addMinute());
    app(FailPackage::class)->execute($officer, $package, SourcingStatus::Failed, 'Tidak ada penawaran');
    expect($package->refresh()->status)->toBe(SourcingStatus::Failed)
        ->and($requisition->refresh()->status)->toBe(RequisitionStatus::Approved)
        ->and($requisition->items()->pluck('sourced_quantity')->all())->toBe(['0.0000', '0.0000']);

    $again = app(ReissuePackage::class)->execute($officer, $package);
    expect($again->parent_package_id)->toBe($package->id)->and($again->status)->toBe(SourcingStatus::Draft)->and($again->submission_deadline)->toBeNull()
        ->and($again->items()->count())->toBe(2)->and($again->participants()->count())->toBe(3)->and($again->criteria()->count())->toBe(3)
        ->and($requisition->refresh()->status)->toBe(RequisitionStatus::InSourcing);
});

it('membatasi pengelolaan RFQ kepada petugas pengadaan', function () {
    $market = $this->market;
    $requisition = $market->requisition();
    $package = $market->draft([], $requisition);

    foreach ([$market->office->requester, $market->office->finance, $market->office->management, superAdmin(), $market->evaluator] as $user) {
        expect(fn () => app(SavePackage::class)->execute($user, $market->packageData([], $requisition)))->toThrow(AuthorizationException::class)
            ->and(fn () => app(PublishPackage::class)->execute($user, $package))->toThrow(AuthorizationException::class)
            ->and(fn () => app(FailPackage::class)->execute($user, $package, SourcingStatus::Cancelled, 'x'))->toThrow(AuthorizationException::class);
    }

    expect($market->evaluator->can('view', $package))->toBeTrue()
        ->and(internalUser(RoleName::TenderCommittee)->can('view', $package))->toBeFalse()
        ->and($market->office->requester->can('view', $package))->toBeFalse()
        ->and($market->vendors[0]->can('view', $package))->toBeFalse()
        ->and(SourcingPackage::query()->visibleTo($market->evaluator)->count())->toBe(1);
});
