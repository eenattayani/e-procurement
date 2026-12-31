<?php

namespace App\Filament\Admin\Pages;

use App\Domain\Invoicing\Models\Invoice;
use App\Domain\Invoicing\PayablesAging;
use App\Filament\Admin\NavigationGroup;
use App\Filament\Admin\Reports\ExportActions;
use App\Filament\Admin\Resources\Invoices\InvoiceResource;
use App\Filament\Shared\Display;
use App\Support\Money\Money;
use BackedEnum;
use Filament\Actions\ActionGroup;
use Filament\Infolists\Components\TextEntry;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use UnitEnum;

class PayablesAgingReport extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClock;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Budgeting;

    protected static ?int $navigationSort = 3;

    protected static ?string $slug = 'payables-aging';

    public static function canAccess(): bool
    {
        return Gate::allows('viewAny', Invoice::class);
    }

    public static function getNavigationLabel(): string
    {
        return __('Umur utang');
    }

    public function getTitle(): string|Htmlable
    {
        return __('Umur utang');
    }

    public function getSubheading(): string
    {
        return __('Invoice yang sudah disetujui dan belum lunas, dihitung sejak jatuh tempo. Nominal setelah PPh dan pembayaran sebagian.');
    }

    /** @return list<ActionGroup> */
    protected function getHeaderActions(): array
    {
        return [ExportActions::make('payables', fn (): array => ['segment' => $this->getTableFilterState('bucket')['value'] ?? null, 'vendor' => $this->getTableFilterState('vendor')['value'] ?? null])];
    }

    public function content(Schema $schema): Schema
    {
        $summary = app(PayablesAging::class)->summary();
        $total = array_reduce($summary, fn (Money $sum, array $row): Money => $sum->add($row['total']), Money::zero());

        return $schema->components([
            Section::make(__('Total :amount', ['amount' => $total->format()]))->columns(['default' => 1, 'sm' => 2, 'lg' => 5])->schema(array_map(
                fn (string $bucket, string $label): TextEntry => TextEntry::make("bucket_{$bucket}")->label($label)->state($summary[$bucket]['total']->format())->weight('bold')->helperText(__(':count invoice', ['count' => $summary[$bucket]['count']])),
                array_keys(PayablesAging::buckets()), PayablesAging::buckets(),
            )),
            EmbeddedTable::make(),
        ]);
    }

    public function table(Table $table): Table
    {
        $aging = app(PayablesAging::class);

        return $table
            ->query(fn (): Builder => $aging->query()->with(['vendor', 'purchaseOrder']))
            ->defaultSort('due_at')
            ->columns([
                TextColumn::make('number')->label(__('Nomor'))->searchable()->color('primary')->url(fn (Invoice $record): string => InvoiceResource::getUrl('view', ['record' => $record]))->description(fn (Invoice $record): string => $record->vendor_invoice_number),
                TextColumn::make('vendor.name')->label(__('Vendor'))->searchable()->wrap()->extraCellAttributes(['style' => 'min-width: 14rem']),
                TextColumn::make('due_at')->label(__('Jatuh tempo'))->date('d/m/Y', 'UTC')->sortable(),
                TextColumn::make('days')->label(__('Lewat'))->state(fn (Invoice $record): string => $aging->daysOverdue($record) === 0 ? '-' : __(':days hari', ['days' => $aging->daysOverdue($record)]))->color(fn (Invoice $record): ?string => $record->isOverdue() ? 'danger' : null),
                Display::moneyColumn('payable', __('Yang dibayar')), Display::moneyColumn('paid_total', __('Sudah dibayar')),
                Display::moneyColumn('outstanding', __('Sisa'))->state(fn (Invoice $record): string => $record->outstanding()->amount),
            ])
            ->filters([
                SelectFilter::make('bucket')->label(__('Umur'))->options(PayablesAging::buckets())->query(fn (Builder $query, array $data): Builder => filled($data['value'] ?? null) ? $aging->inBucket($query, $data['value']) : $query),
                SelectFilter::make('vendor')->label(__('Vendor'))->relationship('vendor', 'name')->searchable(),
            ])
            ->emptyStateHeading(__('Tidak ada utang'))
            ->emptyStateDescription(__('Semua invoice yang disetujui sudah lunas.'));
    }
}
