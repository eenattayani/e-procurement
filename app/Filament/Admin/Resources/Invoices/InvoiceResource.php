<?php

namespace App\Filament\Admin\Resources\Invoices;

use App\Domain\Invoicing\Enums\InvoiceStatus;
use App\Domain\Invoicing\Models\Invoice;
use App\Filament\Admin\NavigationGroup;
use App\Filament\Admin\Resources\Invoices\Pages\ListInvoices;
use App\Filament\Admin\Resources\Invoices\Pages\ViewInvoice;
use App\Filament\Shared\Display;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** Invoice disusun vendor lewat portal, sehingga tidak ada tombol buat di sini. */
class InvoiceResource extends Resource
{
    protected static ?string $model = Invoice::class;

    protected static ?string $slug = 'invoices';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Procurement;

    protected static ?int $navigationSort = 8;

    protected static bool $isGloballySearchable = false;

    protected static ?string $recordTitleAttribute = 'number';

    public static function getModelLabel(): string
    {
        return __('invoice');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Invoice');
    }

    /** @return Builder<Invoice> Draft yang belum pernah diajukan hanya milik vendor */
    public static function getEloquentQuery(): Builder
    {
        return Invoice::query()->whereNotNull('submitted_at');
    }

    public static function infolist(Schema $schema): Schema
    {
        return InvoiceInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['vendor', 'purchaseOrder']))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('number')->label(__('Nomor'))->searchable()->sortable()->description(fn (Invoice $record): string => $record->vendor_invoice_number),
                TextColumn::make('vendor.name')->label(__('Vendor'))->searchable()->wrap()->extraCellAttributes(['style' => 'min-width: 14rem'])->description(fn (Invoice $record): ?string => $record->purchaseOrder?->number),
                Display::moneyColumn('total', __('Total'))->sortable(),
                TextColumn::make('due_at')->label(__('Jatuh tempo'))->date('d/m/Y', 'UTC')->sortable()->placeholder('-')->color(fn (Invoice $record): ?string => $record->isOverdue() ? 'danger' : null)
                    ->description(fn (Invoice $record): ?string => $record->isOverdue() ? __('Lewat jatuh tempo') : null),
                Display::badgeColumn('status'),
            ])
            ->searchPlaceholder(__('Cari nomor internal atau vendor'))
            ->filters([
                SelectFilter::make('status')->label(__('Status'))->multiple()->options(InvoiceStatus::options()),
                SelectFilter::make('vendor')->label(__('Vendor'))->relationship('vendor', 'name')->searchable(),
                Filter::make('overdue')->label(__('Lewat jatuh tempo'))->query(fn (Builder $query) => $query->whereIn('status', InvoiceStatus::payable())->where('due_at', '<', Invoice::today())),
            ])
            ->recordActions([ViewAction::make()])
            ->emptyStateHeading(__('Belum ada invoice'))
            ->emptyStateDescription(__('Invoice yang diajukan vendor lewat portal akan muncul di sini.'));
    }

    public static function getPages(): array
    {
        return ['index' => ListInvoices::route('/'), 'view' => ViewInvoice::route('/{record}')];
    }
}
