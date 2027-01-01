<?php

namespace App\Filament\Admin\Resources\Requisitions;

use App\Domain\Budget\Models\Budget;
use App\Domain\Ordering\Enums\OrderStatus;
use App\Domain\Ordering\Models\PurchaseOrder;
use App\Domain\Requisition\Enums\ProcurementMethod;
use App\Domain\Requisition\Enums\RequisitionStatus;
use App\Domain\Requisition\Models\PurchaseRequisition;
use App\Domain\Requisition\Models\PurchaseRequisitionItem;
use App\Domain\Requisition\RequisitionReadiness;
use App\Domain\Sourcing\Enums\SourcingStatus;
use App\Domain\Sourcing\Models\SourcingPackage;
use App\Filament\Admin\Approvals\ApprovalSections;
use App\Filament\Admin\Resources\PurchaseOrders\PurchaseOrderResource;
use App\Filament\Admin\Resources\Sourcing\SourcingResource;
use App\Filament\Admin\Resources\Tenders\TenderResource;
use App\Filament\Shared\Display;
use App\Support\CustomFields\CustomFieldDisplay;
use App\Support\Money\Quantity;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\RepeatableEntry\TableColumn;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Gate;

final class RequisitionInfolist
{
    public static function configure(Schema $schema): Schema
    {
        /** @var PurchaseRequisition $requisition */
        $requisition = $schema->getRecord();
        $items = $requisition->items()->with(['unit', 'category', 'budget.division', 'planItem.plan'])->get();

        return $schema->columns(1)->components([
            ...self::notices($requisition),
            Section::make(__('Ringkasan'))->columns(['default' => 1, 'sm' => 2, 'lg' => 4])->schema([
                TextEntry::make('number')->label(__('Nomor')),
                Display::badgeEntry('status'),
                Display::badgeEntry('priority', __('Prioritas')),
                TextEntry::make('needed_at')->label(__('Dibutuhkan'))->date('d/m/Y', 'UTC')->placeholder(__('Belum diisi')),
                TextEntry::make('title')->label(__('Judul'))->columnSpan(['sm' => 2]),
                TextEntry::make('division.name')->label(__('Divisi')),
                TextEntry::make('requester.name')->label(__('Pemohon')),
                TextEntry::make('purpose')->label(__('Tujuan'))->placeholder('-')->columnSpanFull(),
                TextEntry::make('method')->label(__('Metode pengadaan'))->placeholder(__('Ditentukan saat diajukan'))->formatStateUsing(fn (ProcurementMethod $state): string => $state->label())
                    ->helperText($requisition->method_override_reason === null ? null : __('Diganti: :reason', ['reason' => $requisition->method_override_reason])),
                Display::moneyEntry('estimated_subtotal', __('Sebelum pajak')),
                Display::moneyEntry('estimated_tax', $requisition->tax_code === null ? __('Pajak') : __('Pajak (:code)', ['code' => $requisition->tax_code])),
                Display::moneyEntry('estimated_total', __('Total estimasi'))->weight('bold'),
                TextEntry::make('unplanned_reason')->label(__('Alasan di luar rencana'))->columnSpanFull()->visible($requisition->is_unplanned)->placeholder(__('Belum diisi')),
                TextEntry::make('copiedFrom.number')->label(__('Disalin dari'))->visible($requisition->copied_from_id !== null),
                ...CustomFieldDisplay::entries($requisition),
            ]),
            Section::make(__('Item'))->schema([
                RepeatableEntry::make('lines')->label(__('Rincian'))->hiddenLabel()->state(fn (): Collection => $items)->placeholder(__('Belum ada item.'))
                    ->table([
                        TableColumn::make(__('Uraian')), TableColumn::make(__('Jumlah')), TableColumn::make(__('Harga satuan')), TableColumn::make(__('Total')),
                        TableColumn::make(__('Rencana')), TableColumn::make(__('Anggaran')),
                    ])
                    ->schema([
                        TextEntry::make('description')->label(__('Uraian'))->helperText(fn (PurchaseRequisitionItem $record): string => implode(' - ', array_filter([$record->category?->name, $record->specification]))),
                        TextEntry::make('quantity')->label(__('Jumlah'))->state(fn (PurchaseRequisitionItem $record): string => Quantity::format($record->quantity).' '.$record->unit?->name)
                            ->helperText(fn (PurchaseRequisitionItem $record): ?string => Quantity::compare($record->closed_quantity, '0') > 0 ? __(':quantity tidak jadi dipesan', ['quantity' => Quantity::format($record->closed_quantity)]) : null),
                        Display::moneyEntry('estimated_price', __('Harga satuan')),
                        Display::moneyEntry('estimated_total', __('Total')),
                        TextEntry::make('planItem.name')->label(__('Rencana'))->placeholder(__('Di luar rencana')),
                        TextEntry::make('budget.code')->label(__('Anggaran'))->placeholder(__('Belum dipilih'))
                            ->helperText(fn (PurchaseRequisitionItem $record): ?string => self::budgetInfo($record->budget)),
                    ]),
            ]),
            ...self::procurement($requisition),
            ApprovalSections::steps($requisition),
            ApprovalSections::timeline($requisition, ['requisition', 'approval']),
        ]);
    }

    /** @return list<Section> Agar pemohon dapat melacak PR-nya sampai PO */
    private static function procurement(PurchaseRequisition $requisition): array
    {
        $itemIds = $requisition->items()->select('id');
        $packages = SourcingPackage::query()->whereHas('items.sources', fn (Builder $sources) => $sources->whereIn('pr_item_id', $itemIds))->orderBy('id')->get()->toBase();
        $orders = PurchaseOrder::query()->whereHas('items.allocations', fn (Builder $allocations) => $allocations->whereIn('pr_item_id', $itemIds))->orderBy('id')->get()->toBase();
        $rows = [
            ...$packages->map(fn (SourcingPackage $package): array => self::documentRow($package->type->label(), $package, ($package->isTender() ? TenderResource::class : SourcingResource::class)::getUrl('view', ['record' => $package])))->all(),
            ...$orders->map(fn (PurchaseOrder $order): array => self::documentRow(__('PO'), $order, PurchaseOrderResource::getUrl('view', ['record' => $order])))->all(),
        ];

        return $rows === [] ? [] : [Section::make(__('Pengadaan'))->schema([
            RepeatableEntry::make('procurement')->hiddenLabel()->state($rows)
                ->table([TableColumn::make(__('Dokumen')), TableColumn::make(__('Nomor')), TableColumn::make(__('Status'))])
                ->schema([
                    TextEntry::make('type')->label(__('Dokumen')),
                    TextEntry::make('number')->label(__('Nomor'))->html(),
                    Display::badgeEntry('status'),
                ]),
        ])];
    }

    /** @return array{type: string, number: string, status: SourcingStatus|OrderStatus} */
    private static function documentRow(string $type, SourcingPackage|PurchaseOrder $record, string $url): array
    {
        $number = e((string) $record->number);

        return ['type' => $type, 'number' => Gate::allows('view', $record) ? '<a class="text-primary-600 underline" href="'.e($url).'">'.$number.'</a>' : $number, 'status' => $record->status];
    }

    private static function budgetInfo(?Budget $budget): ?string
    {
        return $budget === null || ! Gate::allows('view', $budget) ? null : __('Sisa :amount', ['amount' => $budget->available()->format()]);
    }

    /** @return list<Callout> */
    private static function notices(PurchaseRequisition $requisition): array
    {
        $notices = [];
        $latest = $requisition->approvalRequests()->latest('id')->first();
        $reason = $latest?->steps()->whereNotNull('note')->get()->sortByDesc('acted_at')->first()?->note;

        if ($requisition->status === RequisitionStatus::Revision) {
            $notices[] = Callout::make(__('Perlu direvisi'))->warning()->description((string) $reason);
        }

        if ($requisition->status === RequisitionStatus::Rejected) {
            $notices[] = Callout::make(__('PR ditolak'))->danger()->description((string) $reason.' '.__('Salin PR ini bila ingin mengajukan ulang.'));
        }

        if ($requisition->status->isEditable()) {
            $problems = app(RequisitionReadiness::class)->problems($requisition);
            $notices[] = $problems === []
                ? Callout::make(__('Siap diajukan'))->success()->description(__('Sisa anggaran diperiksa saat PR diajukan.'))
                : Callout::make(__('Belum dapat diajukan'))->info()->description(implode(' ', $problems));
        }

        if ($requisition->is_over_budget) {
            $notices[] = Callout::make(__('Melebihi anggaran'))->warning()->description(__('PR ini membutuhkan persetujuan tambahan dari Finance.'));
        }

        return $notices;
    }
}
