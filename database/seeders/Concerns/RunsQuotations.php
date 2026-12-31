<?php

namespace Database\Seeders\Concerns;

use App\Domain\Evaluation\Actions\LockEvaluation;
use App\Domain\Evaluation\Models\Award;
use App\Domain\Evaluation\Models\AwardItem;
use App\Domain\Ordering\Actions\SavePurchaseOrder;
use App\Domain\Ordering\Models\PurchaseOrder;
use App\Domain\Requisition\Models\PurchaseRequisition;
use App\Domain\Sourcing\Actions\OpenBids;
use App\Domain\Sourcing\Actions\PublishPackage;
use App\Domain\Sourcing\Actions\SavePackage;
use App\Domain\Sourcing\Models\SourcingPackage;
use App\Domain\Vendor\Models\VendorUser;
use Illuminate\Support\Facades\Date;

/** RFQ dari PR sampai pemenang dan PO-nya. Dipakai bersama BuildsDocuments dan RunsSourcing. */
trait RunsQuotations
{
    /** Pembuat PR. Kepala divisinya ikut menyetujui. */
    private string $requester = 'requester2';

    /**
     * @param  list<int>  $vendors  Nomor akun vendorNN
     * @param  array<string, mixed>  $overrides
     */
    private function package(PurchaseRequisition $requisition, string $title, array $vendors, int $days, array $overrides = []): SourcingPackage
    {
        return app(SavePackage::class)->execute($this->users['officer'], [
            'title' => $title, 'description' => 'Barang baru, bergaransi, dan dikirim ke gudang operasional (contoh).', 'submission_deadline' => Date::now()->addDays($days)->toIso8601String(),
            'evaluation_method' => 'weighted', 'technical_weight' => '60', 'technical_minimum' => '70', 'award_mode' => 'package',
            'pr_item_ids' => $requisition->items()->pluck('id')->all(), 'vendor_ids' => array_map(fn (int $number): int => $this->vendor($number)->vendor_id, $vendors),
            'evaluator_ids' => [$this->users['committee1']->id, $this->users['committee2']->id], 'administrative_criteria' => [['name' => 'Surat penawaran ditandatangani']],
            'technical_criteria' => [['name' => 'Kesesuaian spesifikasi', 'weight' => '60'], ['name' => 'Garansi dan layanan', 'weight' => '40']], ...$overrides,
        ]);
    }

    /**
     * @param  list<array{string, string}>  $items
     * @param  list<int>  $vendors
     * @param  array<string, mixed>  $overrides
     */
    private function published(string $title, array $items, array $vendors, int $daysAgo, int $days, array $overrides = []): SourcingPackage
    {
        $this->daysAgo($daysAgo + 2);
        $requisition = $this->need($title, $items, $this->requester);
        $this->daysAgo($daysAgo);

        return app(PublishPackage::class)->execute($this->users['officer'], $this->package($requisition, $title, $vendors, $days, $overrides));
    }

    /**
     * @param  list<array{string, string}>  $items
     * @param  list<int>  $vendors
     * @param  list<list<string>>  $prices  Harga satuan per vendor
     * @param  array<string, mixed>  $overrides
     */
    private function opened(string $title, array $items, array $vendors, array $prices, int $daysAgo, array $overrides = []): SourcingPackage
    {
        $package = $this->published($title, $items, $vendors, $daysAgo, 4, $overrides);

        foreach ($vendors as $index => $vendor) {
            $this->bid($package, $vendor, $prices[$index]);
        }

        Date::setTestNow($this->now->copy()->subDays($daysAgo - 4)->addHour());

        return app(OpenBids::class)->execute($this->users['officer'], $package->refresh());
    }

    /** @return list<Award> */
    private function award(SourcingPackage $package, int $daysAgo): array
    {
        $this->daysAgo($daysAgo);
        app(LockEvaluation::class)->execute($this->users['officer'], $package->refresh());
        $this->propose($package);
        $this->approve($package->refresh(), ['manager', 'management']);

        return array_values($package->awards()->with('items')->orderBy('id')->get()->all());
    }

    private function order(Award $award, ?string $quantity = null): PurchaseOrder
    {
        return app(SavePurchaseOrder::class)->execute($this->users['officer'], [
            ...$this->terms(), 'lines' => $award->items->map(fn (AwardItem $item): array => ['id' => $item->id, 'quantity' => $quantity ?? $item->quantity])->all(),
        ], $award);
    }

    private function vendorUser(int $vendorId): VendorUser
    {
        return VendorUser::query()->where('vendor_id', $vendorId)->orderBy('id')->firstOrFail();
    }
}
