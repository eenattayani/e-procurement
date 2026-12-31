<?php

use App\Domain\Administration\Enums\RoleName;
use App\Domain\Approval\Enums\ApprovalDecision;
use App\Domain\Budget\BudgetLedger;
use App\Domain\Invoicing\Actions\MatchInvoice;
use App\Domain\Invoicing\Actions\ReturnInvoice;
use App\Domain\Invoicing\Actions\SubmitInvoiceApproval;
use App\Domain\Invoicing\Enums\InvoiceStatus;
use App\Domain\Invoicing\Models\InvoiceItem;
use App\Domain\Ordering\Actions\AcknowledgePurchaseOrder;
use App\Domain\Ordering\Enums\OrderStatus;
use App\Domain\Planning\PlanRealization;
use App\Domain\Receiving\Actions\CancelReceipt;
use App\Domain\Receiving\Actions\PostReceipt;
use App\Domain\Receiving\Actions\ReturnReceivedItem;
use App\Domain\Receiving\Actions\SaveReceipt;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Settings\UpdateSettings;
use App\Support\Templates\TemplateCode;
use App\Support\Templates\TemplatedNotification;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\Billing;
use Tests\Depot;
use Tests\Market;

beforeEach(function () {
    Storage::fake('private');
    $this->market = new Market(1);
    $this->depot = new Depot($this->market);
    $this->billing = new Billing($this->depot);
});

function returnItem(Depot $depot, $receipt, string $quantity): void
{
    app(ReturnReceivedItem::class)->execute($depot->warehouse, $receipt->items()->first(), ['quantity' => $quantity, 'reason' => 'Rusak', 'returned_at' => now('Asia/Jakarta')->toDateString()]);
}

describe('three-way matching (PRD 4.7)', function () {
    it('cocok dengan PO dan penerimaan, lalu komitmen menjadi realisasi', function () {
        Notification::fake();
        $order = $this->depot->order(['tax_id' => Billing::tax()->id]);
        $this->depot->posted($order, ['6', '0']);
        expect($this->market->budget->refresh()->committed)->toBe('9990000.00');

        $invoice = $this->billing->matched($this->billing->submitted($order, ['6']));
        expect($invoice->status)->toBe(InvoiceStatus::Verification)->and($invoice->items()->sole()->match->only(['quantity_billable', 'is_matched']))->toBe(['quantity_billable' => '6.0000', 'is_matched' => true]);

        app(SubmitInvoiceApproval::class)->execute($this->billing->finance, $invoice, []);
        decide($this->billing->finance, $invoice);
        $invoice->refresh();
        // Rp3.000.000 ditambah PPN Rp330.000.
        expect($invoice->status)->toBe(InvoiceStatus::Approved)->and($invoice->due_at->toDateString())->toBe(now('Asia/Jakarta')->addDays(30)->toDateString())
            ->and($order->items()->first()->invoiced_quantity)->toBe('6.0000')
            ->and($this->market->budget->refresh()->only(['committed', 'realized']))->toBe(['committed' => '6660000.00', 'realized' => '3330000.00'])
            ->and(app(BudgetLedger::class)->discrepancies())->toBe([]);
        Notification::assertSentTo($this->billing->vendor, TemplatedNotification::class, fn ($notification): bool => $notification->code === TemplateCode::InvoiceApproved);

        $months = app(PlanRealization::class)->monthly($this->billing->finance, now()->addMonth()->year);
        expect(collect($months)->reduce(fn (string $sum, array $row): string => bcadd($sum, $row['realized']->amount, 2), '0'))->toBe('3330000.00');
    });

    it('menandai kelebihan jumlah dan selisih harga per baris', function () {
        $order = $this->depot->order();
        $this->depot->posted($order, ['6', '4']);
        $invoice = $this->billing->matched($this->billing->submitted($order, ['8', '4'], ['500000', '950000']));
        expect($invoice->status)->toBe(InvoiceStatus::Mismatch)
            ->and($invoice->items()->with('match')->get()->map(fn (InvoiceItem $item): array => $item->match->only(['quantity_variance', 'price_variance', 'is_matched']))->all())
            ->toBe([['quantity_variance' => '2.0000', 'price_variance' => '0.00', 'is_matched' => false], ['quantity_variance' => '0.0000', 'price_variance' => '-50000.00', 'is_matched' => false]]);

        // Setelah sisanya datang, hanya selisih harga yang tertinggal.
        $this->depot->posted($order, ['4']);
        $invoice = $this->billing->matched($invoice);
        expect($invoice->status)->toBe(InvoiceStatus::Mismatch)->and($invoice->items()->first()->match->is_matched)->toBeTrue();
    });

    it('memakai toleransi dari pengaturan', function () {
        $order = $this->depot->order();
        $this->depot->posted($order, ['9', '4']);
        $invoice = $this->billing->submitted($order, ['10', '4'], ['505000', '1000000']);
        app(UpdateSettings::class)->execute(superAdmin(), ['invoice.quantity_tolerance' => '11.12', 'invoice.price_tolerance' => '0.99']);
        expect($this->billing->matched($invoice)->status)->toBe(InvoiceStatus::Mismatch);
        app(UpdateSettings::class)->execute(superAdmin(), ['invoice.price_tolerance' => '1']);
        expect($this->billing->matched($invoice)->status)->toBe(InvoiceStatus::Verification);
        app(UpdateSettings::class)->execute(superAdmin(), ['invoice.quantity_tolerance' => '11']);
        expect($this->billing->matched($invoice)->status)->toBe(InvoiceStatus::Mismatch);
        expect(fn () => app(UpdateSettings::class)->execute(superAdmin(), ['invoice.price_tolerance' => '-1']))->toThrow(ValidationException::class);
    });

    it('menghitung tagihan yang lebih dulu diajukan dan yang sudah disetujui', function () {
        $order = $this->depot->order();
        $this->depot->posted($order, ['6']);
        $first = $this->billing->submitted($order, ['4']);
        $second = $this->billing->submitted($order, ['4']);
        expect($this->billing->matched($second)->status)->toBe(InvoiceStatus::Mismatch)->and($this->billing->matched($first)->status)->toBe(InvoiceStatus::Verification);
        $this->billing->approved($first);
        expect($this->billing->matched($second)->items()->sole()->match->quantity_billable)->toBe('2.0000');
        app(ReturnInvoice::class)->execute($this->billing->finance, $second, 'Kelebihan jumlah');
    });

    it('retur mengurangi yang dapat ditagih, termasuk sebelum persetujuan terakhir (M12)', function () {
        $order = $this->depot->order();
        $receipt = $this->depot->posted($order, ['6']);
        $invoice = $this->billing->requested($this->billing->submitted($order, ['6']));
        returnItem($this->depot, $receipt, '1');
        expect(fn () => decide($this->billing->finance, $invoice))->toThrow(BusinessRuleException::class, 'mencocokkan ulang')->and($invoice->refresh()->status)->toBe(InvoiceStatus::Verification);

        $invoice = app(MatchInvoice::class)->execute($this->billing->finance, $invoice);
        expect($invoice->status)->toBe(InvoiceStatus::Mismatch)->and($invoice->pendingApproval())->toBeNull()->and($invoice->items()->sole()->match->quantity_variance)->toBe('1.0000');
    });

    it('penerimaan yang sudah ditagih tidak dapat dibatalkan, tetapi dapat diretur (K-20)', function () {
        $order = $this->depot->order();
        $receipt = $this->depot->posted($order, ['6']);
        $this->billing->approved($this->billing->submitted($order, ['6']));
        expect(fn () => app(CancelReceipt::class)->execute($this->depot->warehouse, $receipt, 'x'))->toThrow(BusinessRuleException::class, 'sudah ditagih');
        returnItem($this->depot, $receipt, '2');
        $this->depot->posted($order, ['3']);
        // Diterima 7, sudah ditagih 6.
        expect($this->billing->matched($this->billing->submitted($order, ['2']))->items()->sole()->match->quantity_billable)->toBe('1.0000');
    });
});

describe('persetujuan', function () {
    it('invoice tidak cocok wajib beralasan dan melewati Procurement Manager (PRD 3)', function () {
        $order = $this->depot->order();
        $this->depot->posted($order, ['6']);
        $invoice = $this->billing->matched($this->billing->submitted($order, ['7']));
        expect(fn () => app(SubmitInvoiceApproval::class)->execute($this->billing->finance, $invoice, ['reason' => ' ']))->toThrow(ValidationException::class);
        app(SubmitInvoiceApproval::class)->execute($this->billing->finance, $invoice, ['reason' => 'Satu unit menyusul besok']);
        expect($invoice->pendingApproval()->steps()->count())->toBe(2)->and(fn () => app(ReturnInvoice::class)->execute($this->billing->finance, $invoice, 'x'))->toThrow(BusinessRuleException::class, 'menunggu persetujuan');
        decide($this->billing->finance, $invoice);
        expect($invoice->refresh()->status)->toBe(InvoiceStatus::Mismatch);
        decide($this->market->office->manager, $invoice);
        expect($invoice->refresh()->status)->toBe(InvoiceStatus::Approved)->and($invoice->mismatch_reason)->toBe('Satu unit menyusul besok')->and($order->items()->first()->invoiced_quantity)->toBe('7.0000');
    });

    it('ditolak atau dikembalikan penyetuju', function (ApprovalDecision $decision, InvoiceStatus $status) {
        $order = $this->depot->order();
        $this->depot->posted($order, ['6']);
        $invoice = $this->billing->requested($this->billing->submitted($order, ['6']));
        decide($this->billing->finance, $invoice, $decision, 'Faktur tidak terbaca');
        expect($invoice->refresh()->status)->toBe($status)->and($invoice->return_reason)->toBe('Faktur tidak terbaca')->and($this->market->budget->refresh()->realized)->toBe('0.00');
    })->with([[ApprovalDecision::Reject, InvoiceStatus::Rejected], [ApprovalDecision::Revise, InvoiceStatus::Draft]]);

    it('harga lebih tinggi tidak melewati anggaran, kecuali kebijakannya peringatan', function () {
        $budget = $this->market->office->budget('5000000');
        $requisition = $this->market->requisition([['Kursi', '10', '500000']], $budget);
        $this->market->quote($requisition);
        $order = app(AcknowledgePurchaseOrder::class)->execute($this->depot->vendor, $this->market->sentOrder($this->market->directOrder($requisition)));
        $this->depot->posted($order, ['10']);
        $invoice = $this->billing->requested($this->billing->submitted($order, ['10'], ['510000']), ['reason' => 'Harga naik']);
        decide($this->billing->finance, $invoice);
        expect(fn () => decide($this->market->office->manager, $invoice))->toThrow(BusinessRuleException::class, 'tidak cukup')->and($invoice->refresh()->status)->toBe(InvoiceStatus::Mismatch);

        app(UpdateSettings::class)->execute(superAdmin(), ['budget.overrun_policy' => 'warn']);
        decide($this->market->office->manager, $invoice);
        expect($budget->refresh()->only(['committed', 'realized']))->toBe(['committed' => '0.00', 'realized' => '5100000.00']);
    });
});

describe('pemisahan wewenang (PRD 2 butir 2 dan 3)', function () {
    beforeEach(function () {
        // Satu orang yang memegang peran gudang sekaligus Finance.
        $this->both = internalUser(RoleName::Warehouse, RoleName::Finance);
        $this->order = $this->depot->order();
    });

    it('pencatat penerimaan tidak dapat menyetujui invoice PO itu, termasuk lewat delegasi', function () {
        $receipt = app(SaveReceipt::class)->execute($this->both, $this->depot->data($this->order, ['6']), $this->order);
        app(PostReceipt::class)->execute($this->depot->warehouse, $this->depot->inspect($receipt));
        $invoice = $this->billing->requested($this->billing->submitted($this->order, ['6']));
        expect($invoice->pendingApproval()->excluded_user_ids)->toEqualCanonicalizing([$this->both->id, $this->depot->warehouse->id])->and(fn () => decide($this->both, $invoice))->toThrow(AuthorizationException::class);

        delegate($this->billing->finance, $this->both);
        expect(fn () => decide($this->both, $invoice))->toThrow(AuthorizationException::class);
        decide($this->billing->finance, $invoice);
        expect($invoice->refresh()->status)->toBe(InvoiceStatus::Approved);
    });

    it('mencatat penerimaan saat persetujuan berjalan mencabut haknya, dan penyetuju tidak dapat mencatat penerimaan', function () {
        $this->depot->posted($this->order, ['3']);
        $invoice = $this->billing->requested($this->billing->submitted($this->order, ['3']));
        expect($this->both->can('decide', $invoice->pendingApproval()))->toBeTrue();
        app(SaveReceipt::class)->execute($this->both, $this->depot->data($this->order, ['1']), $this->order);
        expect(fn () => decide($this->both, $invoice))->toThrow(AuthorizationException::class);

        $another = internalUser(RoleName::Warehouse, RoleName::Finance);
        decide($another, $invoice);
        expect(fn () => app(SaveReceipt::class)->execute($another, $this->depot->data($this->order, ['1']), $this->order))->toThrow(BusinessRuleException::class, 'Penyetuju invoice');
        expect($this->order->refresh()->status)->toBe(OrderStatus::PartiallyReceived);
    });

    it('menolak pengajuan bila semua penyetuju adalah pencatat penerimaan', function () {
        $this->billing->finance->forceFill(['is_active' => false])->save();
        $receipt = app(SaveReceipt::class)->execute($this->both, $this->depot->data($this->order, ['6']), $this->order);
        app(PostReceipt::class)->execute($this->depot->warehouse, $this->depot->inspect($receipt));
        $invoice = $this->billing->submitted($this->order, ['6']);
        app(MatchInvoice::class)->execute($this->both, $invoice);
        expect(fn () => app(SubmitInvoiceApproval::class)->execute($this->both, $invoice, []))->toThrow(BusinessRuleException::class, 'tidak memiliki penyetuju');
    });
});
