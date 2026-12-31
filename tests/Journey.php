<?php

namespace Tests;

use App\Domain\Invoicing\Models\Invoice;
use App\Domain\Ordering\Actions\AcknowledgePurchaseOrder;
use App\Domain\Performance\Actions\CreateVendorEvaluations;
use App\Domain\Performance\Actions\SaveVendorEvaluation;
use App\Domain\Performance\Actions\SubmitVendorEvaluation;
use App\Domain\Performance\Enums\PeriodType;
use App\Domain\Performance\EvaluationPeriod;
use App\Domain\Performance\Models\VendorEvaluation;
use App\Domain\Requisition\Enums\ProcurementMethod;
use Carbon\CarbonImmutable;

/** Alur lengkap PR bernilai besar sampai pembayaran, lewat tender atau RFQ menurut metode PR-nya (PRD 9.4). */
final class Journey
{
    public Billing $billing;

    public Invoice $invoice;

    public ProcurementMethod $method;

    public function __construct(public Market $market)
    {
        $requisition = $market->largeRequisition();
        $this->method = $requisition->method;
        $award = $this->method === ProcurementMethod::Tender ? $market->tenderCompleted($requisition)->awards()->sole() : $market->awarded(requisition: $requisition);
        test()->travelBack();

        $depot = new Depot($market);
        $depot->vendor = $award->vendor->users()->firstOrFail();
        $this->billing = new Billing($depot);
        $order = app(AcknowledgePurchaseOrder::class)->execute($depot->vendor, $market->sentOrder($market->order($award)))->refresh();
        $quantities = $order->items()->pluck('quantity')->all();
        $depot->posted($order, $quantities);
        $this->billing->verifiedBank();
        $this->invoice = $this->billing->approved($this->billing->submitted($order, $quantities));
        $this->billing->pay($this->invoice, $this->invoice->payable);
        $this->invoice->refresh();
    }

    /** Penilaian vendor atas PO itu, setelah periodenya berakhir, sampai disetujui. */
    public function evaluation(): VendorEvaluation
    {
        $period = EvaluationPeriod::containing(CarbonImmutable::now('Asia/Jakarta'), PeriodType::Quarter);
        test()->travelTo($period->end()->addDays(2));
        $officer = $this->market->office->officer;
        $evaluation = app(CreateVendorEvaluations::class)->execute($officer, ['period' => $period->key()])->sole();
        $scores = $evaluation->scores()->whereNull('score')->pluck('id')->mapWithKeys(fn (int $id): array => [$id => ['score' => '80', 'note' => null]])->all();
        app(SaveVendorEvaluation::class)->execute($officer, $evaluation, ['scores' => $scores, 'recommendation' => null]);
        app(SubmitVendorEvaluation::class)->execute($officer, $evaluation->refresh());
        decide($this->market->office->manager, $evaluation);
        test()->travelBack();

        return $evaluation->refresh();
    }
}
