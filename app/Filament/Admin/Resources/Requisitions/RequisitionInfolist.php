<?php

namespace App\Filament\Admin\Resources\Requisitions;

use App\Domain\Budget\Models\Budget;
use App\Domain\Requisition\Enums\ProcurementMethod;
use App\Domain\Requisition\Enums\RequisitionStatus;
use App\Domain\Requisition\Models\PurchaseRequisition;
use App\Domain\Requisition\Models\PurchaseRequisitionItem;
use App\Domain\Requisition\RequisitionReadiness;
use App\Filament\Admin\Approvals\ApprovalSections;
use App\Filament\Shared\Display;
use App\Support\CustomFields\CustomFieldDisplay;
use App\Support\Money\Quantity;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\RepeatableEntry\TableColumn;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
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
                        TextEntry::make('quantity')->label(__('Jumlah'))->state(fn (PurchaseRequisitionItem $record): string => Quantity::format($record->quantity).' '.$record->unit?->name),
                        Display::moneyEntry('estimated_price', __('Harga satuan')),
                        Display::moneyEntry('estimated_total', __('Total')),
                        TextEntry::make('planItem.name')->label(__('Rencana'))->placeholder(__('Di luar rencana')),
                        TextEntry::make('budget.code')->label(__('Anggaran'))->placeholder(__('Belum dipilih'))
                            ->helperText(fn (PurchaseRequisitionItem $record): ?string => self::budgetInfo($record->budget)),
                    ]),
            ]),
            ApprovalSections::steps($requisition),
            ApprovalSections::timeline($requisition, ['requisition', 'approval']),
        ]);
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
