<?php

namespace App\Filament\Admin\Resources\Contracts;

use App\Domain\Contract\ContractCeiling;
use App\Domain\Contract\ContractReadiness;
use App\Domain\Contract\Enums\ContractStatus;
use App\Domain\Contract\Models\Contract;
use App\Domain\Contract\Models\ContractAmendment;
use App\Domain\Contract\Models\ContractObligation;
use App\Domain\Ordering\Models\PurchaseOrder;
use App\Domain\Tendering\Models\Guarantee;
use App\Filament\Admin\Approvals\ApprovalSections;
use App\Filament\Admin\Resources\PurchaseOrders\PurchaseOrderResource;
use App\Filament\Shared\ContractSections;
use App\Filament\Shared\Display;
use App\Support\CustomFields\CustomFieldDisplay;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\RepeatableEntry\TableColumn;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Gate;

final class ContractInfolist
{
    public static function configure(Schema $schema): Schema
    {
        /** @var Contract $contract */
        $contract = $schema->getRecord();
        $ceiling = app(ContractCeiling::class);

        return $schema->columns(1)->components([
            ...self::notices($contract),
            Section::make(__('Ringkasan'))->columns(['default' => 1, 'sm' => 2, 'lg' => 4])->schema([
                TextEntry::make('number')->label(__('Nomor')),
                Display::badgeEntry('status'),
                TextEntry::make('vendor.name')->label(__('Vendor'))->columnSpan(['sm' => 2]),
                TextEntry::make('title')->label(__('Judul'))->columnSpan(['sm' => 2]),
                TextEntry::make('award.package.number')->label(__('Sumber'))->placeholder(__('Bukan dari RFQ atau tender')),
                TextEntry::make('creator.name')->label(__('Disusun oleh')),
                TextEntry::make('starts_at')->label(__('Mulai'))->date('d/m/Y', 'UTC'),
                TextEntry::make('ends_at')->label(__('Berakhir'))->date('d/m/Y', 'UTC')->helperText($contract->status === ContractStatus::Active ? __(':days hari lagi', ['days' => max(0, $contract->daysLeft())]) : null),
                TextEntry::make('description')->label(__('Uraian pekerjaan'))->placeholder('-')->columnSpanFull(),
                ...CustomFieldDisplay::entries($contract),
            ]),
            Section::make(__('Nilai dan pemakaian'))->columns(['default' => 1, 'sm' => 2, 'lg' => 4])->schema([
                Display::moneyEntry('value', __('Nilai awal')), Display::moneyEntry('current_value', __('Nilai sekarang'))->weight('bold'),
                TextEntry::make('ordered')->label(__('Total PO'))->state($ceiling->ordered($contract)->format()), TextEntry::make('remaining')->label(__('Sisa untuk PO baru'))->state($ceiling->remaining($contract)->format()),
            ]),
            ContractSections::terms($contract),
            Section::make(__('PO'))->schema([
                RepeatableEntry::make('order_rows')->hiddenLabel()->state(fn () => $contract->orders()->orderBy('id')->get())->placeholder(__('Belum ada PO pada kontrak ini.'))
                    ->table([TableColumn::make(__('Nomor')), TableColumn::make(__('Total')), TableColumn::make(__('Status'))])
                    ->schema([
                        TextEntry::make('number')->label(__('Nomor'))->color('primary')->url(fn (PurchaseOrder $record): ?string => Gate::allows('view', $record) ? PurchaseOrderResource::getUrl('view', ['record' => $record]) : null),
                        Display::moneyEntry('total', __('Total')), Display::badgeEntry('status'),
                    ]),
            ]),
            Section::make(__('Kewajiban vendor'))->schema([
                RepeatableEntry::make('obligation_rows')->hiddenLabel()->state(fn () => $contract->obligations()->with('completer')->get())->placeholder(__('Tidak ada kewajiban yang dicatat.'))
                    ->table([TableColumn::make(__('Kewajiban')), TableColumn::make(__('Batas waktu')), TableColumn::make(__('Dipenuhi')), TableColumn::make(__('Catatan'))])
                    ->schema([
                        TextEntry::make('description')->label(__('Kewajiban')),
                        TextEntry::make('due_at')->label(__('Batas waktu'))->date('d/m/Y', 'UTC')->placeholder('-')->color(fn (ContractObligation $record): ?string => $record->isOverdue() ? 'danger' : null)
                            ->helperText(fn (ContractObligation $record): ?string => $record->isOverdue() ? __('Sudah lewat') : null),
                        TextEntry::make('completed_at')->label(__('Dipenuhi'))->dateTime('d/m/Y H:i')->placeholder(__('Belum'))->helperText(fn (ContractObligation $record): ?string => $record->completer?->name),
                        TextEntry::make('note')->label(__('Catatan'))->placeholder('-'),
                    ]),
            ]),
            Section::make(__('Addendum'))->schema([
                RepeatableEntry::make('amendment_rows')->hiddenLabel()->state(fn () => $contract->amendments()->with(['files', 'approvalRequests'])->get())->placeholder(__('Belum ada addendum.'))
                    ->table([TableColumn::make(__('Nomor')), TableColumn::make(__('Selisih nilai')), TableColumn::make(__('Akhir baru'))->width('7.5rem'), TableColumn::make(__('Alasan')), TableColumn::make(__('Berkas')), TableColumn::make(__('Status'))->width('12rem')])
                    ->schema([
                        TextEntry::make('number')->label(__('Nomor')), Display::moneyEntry('value_change', __('Perubahan nilai')), TextEntry::make('new_ends_at')->label(__('Tanggal akhir baru'))->date('d/m/Y', 'UTC')->placeholder('-'),
                        TextEntry::make('reason')->label(__('Alasan')), Display::files('file_links', fn (ContractAmendment $record) => $record->files), Display::badgeEntry('status'),
                    ]),
            ]),
            Section::make(__('Jaminan'))->schema([
                RepeatableEntry::make('guarantee_rows')->hiddenLabel()->state(fn () => $contract->guarantees()->with('files')->orderBy('id')->get())->placeholder(__('Belum ada jaminan.'))
                    ->table([TableColumn::make(__('Penerbit')), TableColumn::make(__('Nomor')), TableColumn::make(__('Nilai')), TableColumn::make(__('Berlaku sampai')), TableColumn::make(__('Berkas')), TableColumn::make(__('Status'))])
                    ->schema([
                        TextEntry::make('issuer')->label(__('Penerbit')), TextEntry::make('number')->label(__('Nomor')), Display::moneyEntry('amount', __('Nilai')),
                        TextEntry::make('valid_until')->label(__('Berlaku sampai'))->date('d/m/Y', 'UTC')->color(fn (Guarantee $record): ?string => $record->isExpired(Contract::today()) ? 'danger' : null),
                        Display::files('file_links', fn (Guarantee $record) => $record->files), Display::badgeEntry('status'),
                    ]),
            ]),
            ApprovalSections::steps($contract),
            ApprovalSections::timeline($contract, ['contract', 'approval']),
        ]);
    }

    /** @return list<Callout> */
    private static function notices(Contract $contract): array
    {
        $notices = [];

        if ($contract->status === ContractStatus::Draft) {
            $problems = app(ContractReadiness::class)->problems($contract);
            $notices[] = $problems === [] ? Callout::make(__('Siap diajukan'))->success() : Callout::make(__('Belum dapat diajukan'))->info()->description(implode(' ', $problems));
        }

        if ($contract->status === ContractStatus::Active && $contract->daysLeft() <= 90) {
            $notices[] = Callout::make(__('Kontrak berakhir :days hari lagi', ['days' => max(0, $contract->daysLeft())]))->warning()->description(__('Ajukan addendum bila perlu diperpanjang.'));
        }

        if ($contract->status === ContractStatus::Expired) {
            $notices[] = Callout::make(__('Masa berlaku sudah lewat'))->warning()->description(__('PO baru ditolak. Ajukan addendum untuk memperpanjang, atau selesaikan kontraknya.'));
        }

        if (in_array($contract->status, [ContractStatus::Terminated, ContractStatus::Cancelled], true)) {
            $notices[] = Callout::make($contract->status->label())->danger()->description((string) $contract->close_reason);
        }

        return $notices;
    }
}
