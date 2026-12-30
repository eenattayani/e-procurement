<?php

namespace App\Filament\Admin\Resources\Requisitions\RelationManagers;

use App\Domain\Ordering\Actions\RecordDirectQuote;
use App\Domain\Ordering\Actions\RemoveDirectQuote;
use App\Domain\Ordering\Models\DirectQuote;
use App\Domain\Requisition\Enums\ProcurementMethod;
use App\Domain\Requisition\Enums\RequisitionStatus;
use App\Domain\Requisition\Models\PurchaseRequisition;
use App\Domain\Vendor\Models\Vendor;
use App\Domain\Vendor\VendorEligibility;
use App\Filament\Concerns\RunsActions;
use App\Filament\Shared\Display;
use App\Filament\Shared\Fields\MoneyInput;
use App\Filament\Shared\Vendors\VendorForm;
use App\Support\Settings\Settings;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;

/** Penawaran untuk pembelian langsung (K-11). */
class DirectQuotesRelationManager extends RelationManager
{
    use RunsActions;

    protected static string $relationship = 'directQuotes';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('Penawaran pembelian langsung');
    }

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return $ownerRecord instanceof PurchaseRequisition && $ownerRecord->method === ProcurementMethod::Direct && Gate::allows('viewAny', DirectQuote::class);
    }

    public function isReadOnly(): bool
    {
        return false;
    }

    public function table(Table $table): Table
    {
        return $table
            ->modelLabel(__('penawaran'))
            ->description(__('Minimal :min vendor sebelum PO dapat diajukan.', ['min' => app(Settings::class)->integer('procurement.direct_min_quotes')]))
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['vendor', 'file', 'recorder']))
            ->defaultSort('amount')
            ->columns([
                TextColumn::make('vendor.name')->label(__('Vendor'))->wrap(),
                TextColumn::make('quoted_at')->label(__('Tanggal'))->date('d/m/Y', 'UTC'),
                Display::moneyColumn('amount', __('Nilai')),
                TextColumn::make('note')->label(__('Catatan'))->placeholder('-')->wrap(),
                TextColumn::make('recorder.name')->label(__('Dicatat oleh')),
            ])
            ->headerActions([
                Action::make('record')->label(__('Catat penawaran'))->icon(Heroicon::OutlinedPlus)->visible(fn (): bool => $this->canRecord())
                    ->schema([
                        Select::make('vendor_id')->label(__('Vendor'))->required()->searchable()->options(fn (): array => app(VendorEligibility::class)->apply(Vendor::query())->orderBy('name')->pluck('name', 'id')->all()),
                        MoneyInput::make('amount')->label(__('Nilai penawaran'))->required(),
                        DatePicker::make('quoted_at')->label(__('Tanggal penawaran'))->required()->default(fn (): string => now(app(Settings::class)->timezone())->toDateString()),
                        Textarea::make('note')->label(__('Catatan'))->maxLength(1000),
                        VendorForm::upload(__('Berkas penawaran')),
                    ])
                    ->action(function (array $data): void {
                        self::runInModal(fn () => app(RecordDirectQuote::class)->execute(auth()->user(), $this->requisition(), $data));
                        Notification::make()->success()->title(__('Penawaran dicatat'))->send();
                    }),
            ])
            ->recordActions([
                Action::make('download')->label(__('Unduh'))->icon(Heroicon::OutlinedArrowDownTray)->color('gray')->url(fn (DirectQuote $record): ?string => $record->file?->url())->openUrlInNewTab(),
                Action::make('remove')->label(__('Hapus'))->icon(Heroicon::OutlinedTrash)->color('danger')->requiresConfirmation()->visible(fn (): bool => $this->canRecord())
                    ->action(function (DirectQuote $record): void {
                        self::runInModal(fn () => app(RemoveDirectQuote::class)->execute(auth()->user(), $record));
                        Notification::make()->success()->title(__('Penawaran dihapus'))->send();
                    }),
            ])
            ->emptyStateHeading(__('Belum ada penawaran'));
    }

    private function requisition(): PurchaseRequisition
    {
        /** @var PurchaseRequisition */
        return $this->getOwnerRecord();
    }

    private function canRecord(): bool
    {
        return Gate::allows('create', DirectQuote::class) && in_array($this->requisition()->status, [RequisitionStatus::Approved, RequisitionStatus::InSourcing, RequisitionStatus::PartiallyOrdered], true);
    }
}
