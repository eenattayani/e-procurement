<?php

namespace Database\Seeders\Concerns;

use App\Domain\Budget\Models\Budget;
use App\Domain\Evaluation\Actions\DeclareConflict;
use App\Domain\Evaluation\Actions\ProposeAward;
use App\Domain\Evaluation\Actions\SaveScores;
use App\Domain\Evaluation\Enums\CriterionStage;
use App\Domain\Evaluation\Models\EvaluationCriterion;
use App\Domain\Evaluation\Models\EvaluationResult;
use App\Domain\Master\Models\PaymentTerm;
use App\Domain\Master\Models\Tax;
use App\Domain\Ordering\Actions\SubmitPurchaseOrder;
use App\Domain\Ordering\Models\PurchaseOrder;
use App\Domain\Requisition\Models\PurchaseRequisition;
use App\Domain\Sourcing\Actions\SubmitBid;
use App\Domain\Sourcing\Models\SourcingItem;
use App\Domain\Sourcing\Models\SourcingPackage;
use App\Domain\Vendor\Models\VendorUser;
use Database\Seeders\DemoPdf;
use Illuminate\Support\Facades\Date;

/** Langkah pengadaan yang sama untuk contoh RFQ, tender, dan pemenuhan PO. Dipakai bersama BuildsDocuments. */
trait RunsSourcing
{
    private Budget $budget;

    /** @param list<array{string, string}> $items Kode barang dan jumlah */
    private function need(string $title, array $items, string $requester = 'requester2'): PurchaseRequisition
    {
        $requisition = $this->requisition($this->users[$requester], $title, array_map(fn (array $item): array => [...$item, $this->budget], $items), ['unplanned_reason' => 'Kebutuhan operasional tambahan (contoh).']);
        $this->submit($requisition);
        $this->approve($requisition, ['head', 'head2', 'manager', 'management']);

        return $requisition->refresh();
    }

    /** @param list<string> $prices */
    private function bid(SourcingPackage $package, int $vendor, array $prices): void
    {
        app(SubmitBid::class)->execute($this->vendor($vendor), $package, [
            'items' => $package->items()->get()->values()->map(fn (SourcingItem $item, int $index): array => ['id' => $item->id, 'unit_price' => $prices[$index], 'discount' => '0', 'note' => null])->all(),
            'delivery_days' => 10 + $vendor, 'valid_until' => $this->now->copy()->addDays(60)->toDateString(), 'note' => 'Garansi resmi satu tahun (contoh).', 'files' => [DemoPdf::make("Surat penawaran {$package->number} - vendor {$vendor}")],
            ...($package->isTwoEnvelope() ? ['technical_files' => [DemoPdf::make("Dokumen teknis {$package->number} - vendor {$vendor}")]] : []),
        ]);
    }

    /** @param list<list<string>> $scores Nilai teknis per peserta menurut urutan undangan */
    private function score(SourcingPackage $package, string $evaluator, array $scores): void
    {
        $user = $this->users[$evaluator];

        if ($package->members()->where('user_id', $user->id)->value('has_conflict') === null) {
            app(DeclareConflict::class)->execute($user, $package, ['has_conflict' => false, 'note' => null]);
        }

        foreach ($package->participants()->orderBy('id')->pluck('id') as $index => $participant) {
            $technical = 0;
            $rows = $package->criteria()->get()->toBase()->mapWithKeys(function (EvaluationCriterion $criterion) use ($scores, $index, &$technical): array {
                return [$criterion->id => $criterion->stage === CriterionStage::Administrative ? ['passed' => true] : ['score' => $scores[$index][$technical++]]];
            })->all();
            app(SaveScores::class)->execute($user, $package, $participant, $rows);
        }
    }

    private function propose(SourcingPackage $package): void
    {
        $winners = $package->results()->where('rank', 1)->get()->toBase()->mapWithKeys(fn (EvaluationResult $result): array => [$result->sourcing_item_id ?? 0 => $result->participant_id])->all();
        app(ProposeAward::class)->execute($this->users['officer'], $package->refresh(), ['winners' => $winners]);
    }

    private function approvedOrder(PurchaseOrder $order, int $daysAgo): PurchaseOrder
    {
        app(SubmitPurchaseOrder::class)->execute($this->users['officer'], $order);
        $this->daysAgo($daysAgo);
        $this->approve($order->refresh(), ['manager', 'management', 'finance']);

        return $order->refresh();
    }

    /** @return array<string, mixed> */
    private function terms(): array
    {
        return [
            'payment_term_id' => PaymentTerm::query()->where('code', 'NET30')->firstOrFail()->id, 'delivery_at' => $this->now->copy()->addDays(21)->toDateString(),
            'delivery_address' => 'Gudang Operasional, Jalan Contoh No. 5, Jakarta (fiktif)', 'note' => null, 'withholding_tax_id' => null,
            'tax_id' => Tax::query()->where('code', 'PPN')->validOn(Date::now()->toDateString())->firstOrFail()->id,
        ];
    }

    private function participant(SourcingPackage $package, int $vendor): int
    {
        return $package->participants()->where('vendor_id', $this->vendor($vendor)->vendor_id)->firstOrFail()->id;
    }

    private function vendor(int $number): VendorUser
    {
        return VendorUser::query()->with('vendor')->where('email', sprintf('vendor%02d@demo.test', $number))->firstOrFail();
    }
}
