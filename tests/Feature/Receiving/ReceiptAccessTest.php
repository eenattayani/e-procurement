<?php

use App\Domain\Administration\Enums\RoleName;
use App\Domain\Contract\Enums\TermStatus;
use App\Domain\Ordering\Enums\OrderStatus;
use App\Domain\Receiving\Actions\AttachReceiptFile;
use App\Domain\Receiving\Actions\CancelReceipt;
use App\Domain\Receiving\Actions\InspectReceipt;
use App\Domain\Receiving\Actions\PostReceipt;
use App\Domain\Receiving\Actions\RemoveReceiptFile;
use App\Domain\Receiving\Actions\ReturnReceivedItem;
use App\Domain\Receiving\Actions\SaveReceipt;
use App\Domain\Receiving\Enums\ReceiptFileKind;
use App\Domain\Receiving\Enums\ReceiptStatus;
use App\Domain\Receiving\Models\Receipt;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Modules\Module;
use App\Support\Modules\SetModuleState;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\Agreement;
use Tests\Depot;
use Tests\Market;

beforeEach(function () {
    Storage::fake('private');
    $this->market = new Market(1);
    $this->depot = new Depot($this->market);
});

describe('berkas', function () {
    it('foto dan surat jalan sampai disahkan, lalu BAST dibuat sekali', function () {
        $receipt = $this->depot->draft($this->depot->order(), ['1']);
        $photo = app(AttachReceiptFile::class)->execute($this->depot->warehouse, $receipt, UploadedFile::fake()->image('kursi.jpg'), ReceiptFileKind::Photo);
        app(AttachReceiptFile::class)->execute($this->depot->warehouse, $receipt, pdfUpload('sj.pdf'), ReceiptFileKind::DeliveryNote);
        expect(fn () => app(AttachReceiptFile::class)->execute($this->depot->warehouse, $receipt, pdfUpload(), ReceiptFileKind::Photo))->toThrow(ValidationException::class)
            ->and(fn () => app(AttachReceiptFile::class)->execute($this->depot->warehouse, $receipt, pdfUpload(), ReceiptFileKind::Minutes))->toThrow(ValidationException::class);
        app(RemoveReceiptFile::class)->execute($this->depot->warehouse, $receipt, $photo);

        $receipt = app(PostReceipt::class)->execute($this->depot->warehouse, $this->depot->inspect($receipt));
        $files = $receipt->files()->pluck('collection')->all();
        expect($files)->toEqualCanonicalizing(['receipt_delivery_note', 'receipt_minutes'])->and(Storage::disk('private')->get($receipt->refresh()->minutes()->path))->toStartWith('%PDF');
        expect(fn () => app(AttachReceiptFile::class)->execute($this->depot->warehouse, $receipt, pdfUpload(), ReceiptFileKind::DeliveryNote))->toThrow(BusinessRuleException::class);
    });
});

describe('progres jasa per termin', function () {
    beforeEach(function () {
        $agreement = new Agreement($this->market);
        $this->contract = $agreement->active(['vendor_id' => $this->depot->vendor->vendor_id, 'terms' => [['name' => 'Tahap 1', 'percentage' => '33.3333'], ['name' => 'Tahap 2', 'percentage' => '33.3333'], ['name' => 'Tahap 3', 'percentage' => '33.3334']]]);
        $this->order = $this->depot->order(['contract_id' => $this->contract->id], [['Jasa instalasi', '1', '9000000']]);
        $this->terms = $this->contract->terms()->get();
    });

    it('menghitung jumlah dari persentase dan termin terakhir mengambil sisanya', function () {
        $quantities = [];

        foreach ($this->terms as $term) {
            $receipt = $this->depot->posted($this->order, overrides: ['contract_term_id' => $term->id]);
            $quantities[] = $receipt->items()->sole()->quantity_accepted;
            expect($receipt->type->value)->toBe('service')->and($term->refresh()->status)->toBe(TermStatus::Received);
        }

        expect($quantities)->toBe(['0.3333', '0.3333', '0.3334'])->and($this->order->refresh()->status)->toBe(OrderStatus::Received);
    });

    it('menolak termin ganda, campuran, penolakan sebagian, dan retur', function () {
        $receipt = $this->depot->draft($this->order, overrides: ['contract_term_id' => $this->terms[0]->id]);
        expect(fn () => $this->depot->draft($this->order, overrides: ['contract_term_id' => $this->terms[0]->id]))->toThrow(ValidationException::class)
            ->and(fn () => $this->depot->draft($this->order, ['1']))->toThrow(BusinessRuleException::class, 'per termin')
            ->and(fn () => $this->depot->inspect($receipt, ['0.1']))->toThrow(ValidationException::class);

        $receipt = app(PostReceipt::class)->execute($this->depot->warehouse, $this->depot->inspect($receipt));
        expect(fn () => app(ReturnReceivedItem::class)->execute($this->depot->warehouse, $receipt->items()->sole(), ['quantity' => '0.1', 'reason' => 'x', 'returned_at' => now('Asia/Jakarta')->toDateString()]))->toThrow(BusinessRuleException::class);

        app(CancelReceipt::class)->execute($this->depot->warehouse, $receipt, 'Belum selesai');
        expect($this->terms[0]->refresh()->status)->toBe(TermStatus::Pending);
    });

    it('melanjutkan sisanya per jumlah setelah modul Kontrak dimatikan', function () {
        $this->depot->posted($this->order, overrides: ['contract_term_id' => $this->terms[0]->id]);
        app(SetModuleState::class)->execute(superAdmin(), Module::Contract, false);
        expect(fn () => $this->depot->draft($this->order, overrides: ['contract_term_id' => $this->terms[1]->id]))->toThrow(Exception::class);
        $this->depot->posted($this->order, ['0.6667']);
        expect($this->order->refresh()->status)->toBe(OrderStatus::Received);
    });
});

describe('hak akses', function () {
    it('hanya Warehouse, dan pembuat PO ditolak di setiap langkah (PRD 2 butir 3)', function () {
        $order = $this->depot->order();

        foreach ([RoleName::Finance, RoleName::ProcurementOfficer, RoleName::Auditor, RoleName::SuperAdmin, RoleName::Requester] as $role) {
            expect(fn () => app(SaveReceipt::class)->execute(internalUser($role), $this->depot->data($order, ['1']), $order))->toThrow(AuthorizationException::class);
        }

        // Pembuat PO yang juga memegang peran Warehouse tetap ditolak.
        $officer = $this->market->office->officer;
        $officer->assignRole(RoleName::Warehouse->value);
        expect(fn () => app(SaveReceipt::class)->execute($officer->refresh(), $this->depot->data($order, ['1']), $order))->toThrow(BusinessRuleException::class, 'Pembuat PO');
        $receipt = $this->depot->draft($order, ['1']);
        expect(fn () => app(SaveReceipt::class)->execute($officer, $this->depot->data($order, ['2']), $receipt))->toThrow(BusinessRuleException::class)
            ->and(fn () => app(InspectReceipt::class)->execute($officer, $receipt, ['items' => [$receipt->items()->sole()->id => ['accepted' => '1']]]))->toThrow(BusinessRuleException::class);
        $receipt = $this->depot->inspect($receipt);
        expect(fn () => app(PostReceipt::class)->execute($officer, $receipt))->toThrow(BusinessRuleException::class)
            ->and(fn () => app(CancelReceipt::class)->execute($officer, $receipt, 'x'))->toThrow(BusinessRuleException::class)
            ->and(Receipt::query()->sole()->status)->toBe(ReceiptStatus::Inspected);
    });

    it('vendor hanya membaca penerimaan miliknya yang sudah disahkan', function () {
        $order = $this->depot->order();
        $draft = $this->depot->draft($order, ['1']);
        $posted = $this->depot->posted($order, ['2']);
        $other = $this->market->vendor();
        expect($this->depot->vendor->can('view', $draft))->toBeFalse()->and($this->depot->vendor->can('view', $posted))->toBeTrue()->and($other->can('view', $posted))->toBeFalse();

        $this->actingAs($other, 'vendor')->get($posted->minutes()->url())->assertNotFound();
    });

    it('BAST diunduh vendor pemilik', function () {
        $posted = $this->depot->posted($this->depot->order(), ['2']);
        $this->actingAs($this->depot->vendor, 'vendor')->get($posted->minutes()->url())->assertOk();
    });
});
