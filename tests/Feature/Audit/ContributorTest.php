<?php

use App\Domain\Administration\Enums\RoleName;
use App\Domain\Approval\SegregationOfDuties;
use App\Domain\Contract\Actions\SaveContract;
use App\Domain\Contract\Actions\SubmitContract;
use App\Domain\Contract\Enums\ContractStatus;
use App\Domain\Evaluation\Actions\LockEvaluation;
use App\Domain\Invoicing\Enums\InvoiceStatus;
use App\Domain\Ordering\Actions\RevisePurchaseOrder;
use App\Domain\Ordering\Actions\SavePurchaseOrder;
use App\Domain\Ordering\Actions\SubmitPurchaseOrder;
use App\Domain\Ordering\Enums\OrderStatus;
use App\Domain\Planning\Actions\SavePlanItem;
use App\Domain\Receiving\Actions\CancelReceipt;
use App\Domain\Receiving\Actions\InspectReceipt;
use App\Domain\Receiving\Actions\PostReceipt;
use App\Domain\Receiving\Actions\ReopenReceipt;
use App\Domain\Receiving\Actions\SaveReceipt;
use App\Domain\Sourcing\Actions\PublishPackage;
use App\Domain\Sourcing\Actions\SavePackage;
use App\Domain\Sourcing\Enums\SourcingStatus;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Storage;
use Tests\Agreement;
use Tests\Billing;
use Tests\Depot;
use Tests\Market;

/**
 * AUDIT A-02 dan A-03. Yang ikut menyusun isi dokumen adalah pembuatnya juga (PRD 2 butir 1 sampai 3),
 * walau dokumen itu dibuka dan diajukan orang lain.
 */
beforeEach(function () {
    Storage::fake('private');
    $this->market = new Market;
    $this->office = $this->market->office;
    $this->editor = $this->office->manager;
    $this->other = internalUser(RoleName::ProcurementManager);
});

describe('persetujuan', function () {
    it('menolak penyunting PO sebagai penyetuju, juga lewat delegasi ke dan darinya', function () {
        $award = $this->market->awarded();
        $order = $this->market->order($award);
        app(SavePurchaseOrder::class)->execute($this->editor, $this->market->orderData($award, overrides: ['delivery_address' => 'Alamat pilihan penyunting']), $order);
        app(SubmitPurchaseOrder::class)->execute($this->office->officer, $order->refresh());

        $deputy = internalUser(RoleName::Warehouse);
        delegate($this->editor, $deputy);
        delegate($this->other, $this->editor);
        expect(fn () => decide($this->editor, $order))->toThrow(AuthorizationException::class)->and(fn () => decide($deputy, $order))->toThrow(AuthorizationException::class)
            ->and($order->refresh()->status)->toBe(OrderStatus::PendingApproval);

        decide($this->other, $order);
        expect($order->refresh()->status)->toBe(OrderStatus::Approved);
    });

    it('melarang penyunting hanya pada versi yang disuntingnya', function () {
        $award = $this->market->awarded();
        $order = $this->market->order($award);
        app(SavePurchaseOrder::class)->execute($this->editor, $this->market->orderData($award), $order);
        app(SubmitPurchaseOrder::class)->execute($this->office->officer, $order->refresh());
        decide($this->other, $order);

        // Isi versi pertama sudah disetujui orang lain. Versi kedua hanya diubah petugas.
        app(RevisePurchaseOrder::class)->execute($this->office->officer, $order->refresh(), 'Ganti alamat');
        app(SavePurchaseOrder::class)->execute($this->office->officer, $this->market->orderData($award, overrides: ['delivery_address' => 'Gudang dua']), $order->refresh());
        app(SubmitPurchaseOrder::class)->execute($this->office->officer, $order->refresh());
        decide($this->editor, $order);
        expect($order->refresh()->status)->toBe(OrderStatus::Approved);
    });

    it('menolak penyunting kontrak sebagai penyetuju', function () {
        $agreement = new Agreement($this->market);
        $contract = $agreement->draft();
        app(SaveContract::class)->execute($agreement->reviewer, $agreement->data(['title' => 'Judul dari penyunting']), $contract);
        $third = internalUser(RoleName::Legal);
        app(SubmitContract::class)->execute($agreement->legal, $contract->refresh());
        expect(fn () => decide($agreement->reviewer, $contract))->toThrow(AuthorizationException::class);
        decide($third, $contract);
        decide($this->office->management, $contract);
        expect($contract->refresh()->status)->toBe(ContractStatus::Active);
    });

    it('tidak memberi kepala divisi jalan mengubah rencana yang akan disetujuinya', function () {
        $plan = $this->office->draftPlan();
        expect(fn () => app(SavePlanItem::class)->execute($this->office->head, $plan, planItemData(['name' => 'Titipan kepala divisi'])))->toThrow(AuthorizationException::class);
    });

    it('menolak penyunting paket sebagai penyetuju pemenangnya', function () {
        $requisition = $this->market->requisition();
        $package = $this->market->draft(requisition: $requisition);
        app(SavePackage::class)->execute($this->editor, $this->market->packageData(['technical_minimum' => '75'], $requisition), $package);
        app(PublishPackage::class)->execute($this->office->officer, $package->refresh());
        foreach ([['5000000', '2000000'], ['4500000', '1900000'], ['4800000', '2100000']] as $vendor => $prices) {
            $this->market->bid($package, $vendor, $prices);
        }
        $this->market->open($package);
        $this->market->score($package, [['80', '80'], ['80', '80'], ['80', '80']]);
        app(LockEvaluation::class)->execute($this->office->officer, $package->refresh());
        $package = $this->market->propose($package->refresh());

        expect(fn () => decide($this->editor, $package))->toThrow(AuthorizationException::class)->and($package->refresh()->status)->toBe(SourcingStatus::AwardApproval);
        decide($this->other, $package);
        expect($package->refresh()->status)->toBe(SourcingStatus::Awarded);
    });
});

describe('penerimaan', function () {
    beforeEach(function () {
        $this->depot = new Depot($this->market);
        $this->billing = new Billing($this->depot);
        $this->both = internalUser(RoleName::Warehouse, RoleName::Finance);
    });

    it('menolak penyunting PO mencatat penerimaannya (PRD 2 butir 3)', function () {
        $requisition = $this->market->requisition([['Kursi', '10', '500000']]);
        $this->market->quote($requisition);
        $order = $this->market->directOrder($requisition);
        $editor = internalUser(RoleName::ProcurementOfficer, RoleName::Warehouse);
        app(SavePurchaseOrder::class)->execute($editor, $this->market->directData($requisition), $order);
        expect(app(SegregationOfDuties::class)->receivingProblem($editor, $order->refresh()))->toContain('Pembuat PO');
        // Tetap berlaku setelah PO disetujui dan direvisi orang lain.
        app(RevisePurchaseOrder::class)->execute($this->office->officer, $this->market->approvedOrder($order->refresh()), 'x');
        expect(app(SegregationOfDuties::class)->receivingProblem($editor, $order->refresh()))->toContain('Pembuat PO');
    });

    it('menolak penyetuju invoice yang pernah menyentuh penerimaan PO itu', function (Closure $touch) {
        $order = $this->depot->order();
        $touch($this->depot, $order, $this->both);
        $this->depot->posted($order->refresh(), ['4']);
        $invoice = $this->billing->requested($this->billing->submitted($order, ['4']));

        expect(fn () => decide($this->both, $invoice))->toThrow(AuthorizationException::class);
        decide($this->billing->finance, $invoice);
        expect($invoice->refresh()->status)->toBe(InvoiceStatus::Approved);
    })->with([
        'mengubah draft orang lain' => [function (Depot $depot, $order, $user) {
            $receipt = $depot->draft($order, ['5']);
            app(SaveReceipt::class)->execute($user, $depot->data($order, ['2']), $receipt);
            app(PostReceipt::class)->execute($depot->warehouse, $depot->inspect($receipt->refresh()));
        }],
        'memeriksa, lalu diperiksa ulang orang lain' => [function (Depot $depot, $order, $user) {
            $receipt = $depot->draft($order, ['2']);
            app(InspectReceipt::class)->execute($user, $receipt, ['items' => $receipt->items()->pluck('id')->mapWithKeys(fn ($id) => [$id => ['accepted' => '2', 'nonconformity' => null]])->all()]);
            app(ReopenReceipt::class)->execute($depot->warehouse, $receipt->refresh());
            app(PostReceipt::class)->execute($depot->warehouse, $depot->inspect($receipt->refresh()));
        }],
        'membatalkan penerimaan orang lain' => [function (Depot $depot, $order, $user) {
            app(CancelReceipt::class)->execute($user, $depot->posted($order, ['2']), 'Salah catat');
        }],
    ]);
});
