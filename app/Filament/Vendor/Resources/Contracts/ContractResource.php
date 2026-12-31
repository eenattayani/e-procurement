<?php

namespace App\Filament\Vendor\Resources\Contracts;

use App\Domain\Contract\Enums\AmendmentStatus;
use App\Domain\Contract\Enums\ContractStatus;
use App\Domain\Contract\Models\Contract;
use App\Domain\Contract\Models\ContractAmendment;
use App\Domain\Contract\Models\ContractObligation;
use App\Filament\Shared\ContractSections;
use App\Filament\Shared\Display;
use App\Filament\Vendor\Resources\Contracts\Pages\ListContracts;
use App\Filament\Vendor\Resources\Contracts\Pages\ViewContract;
use App\Filament\Vendor\VendorAccount;
use App\Support\Modules\BelongsToModule;
use App\Support\Modules\Module;
use App\Support\Modules\Modules;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\RepeatableEntry\TableColumn;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** Kontrak milik vendor yang sudah pernah berlaku. Catatan internal dan jaminan tidak ditampilkan. */
class ContractResource extends Resource
{
    use BelongsToModule;

    protected static ?string $model = Contract::class;

    protected static ?string $slug = 'contracts';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    protected static ?int $navigationSort = 3;

    protected static ?string $recordTitleAttribute = 'number';

    public static function getModule(): Module
    {
        return Module::Contract;
    }

    public static function getModelLabel(): string
    {
        return __('kontrak');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Kontrak');
    }

    public static function canAccess(): bool
    {
        return app(Modules::class)->isEnabled(self::getModule()) && VendorAccount::find() !== null;
    }

    /** @return Builder<Contract> */
    public static function getEloquentQuery(): Builder
    {
        return Contract::query()->scopes(['forVendor' => [VendorAccount::current()]]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('number')->label(__('Nomor'))->searchable(),
                TextColumn::make('title')->label(__('Judul'))->searchable()->wrap(),
                Display::moneyColumn('current_value', __('Nilai')),
                TextColumn::make('ends_at')->label(__('Berakhir'))->date('d/m/Y', 'UTC')->sortable(),
                Display::badgeColumn('status'),
            ])
            ->recordActions([ViewAction::make()])
            ->emptyStateHeading(__('Belum ada kontrak'))
            ->emptyStateDescription(__('Kontrak perusahaan Anda yang sudah berlaku akan muncul di sini.'));
    }

    public static function infolist(Schema $schema): Schema
    {
        /** @var Contract $contract */
        $contract = $schema->getRecord();

        return $schema->columns(1)->components([
            ...($contract->status === ContractStatus::Terminated ? [Callout::make(__('Kontrak dihentikan'))->danger()->description((string) $contract->close_reason)] : []),
            Section::make(__('Ringkasan'))->columns(['default' => 1, 'sm' => 2, 'lg' => 4])->schema([
                TextEntry::make('number')->label(__('Nomor')), Display::badgeEntry('status'), TextEntry::make('title')->label(__('Judul'))->columnSpan(['sm' => 2]),
                Display::moneyEntry('current_value', __('Nilai')), TextEntry::make('starts_at')->label(__('Mulai'))->date('d/m/Y', 'UTC'), TextEntry::make('ends_at')->label(__('Berakhir'))->date('d/m/Y', 'UTC'),
                Display::files('file_links', fn (Contract $record) => $record->attachments()->orderBy('id')->get())->label(__('Dokumen')),
                TextEntry::make('description')->label(__('Uraian pekerjaan'))->placeholder('-')->columnSpanFull(),
            ]),
            ContractSections::terms($contract),
            Section::make(__('Kewajiban Anda'))->schema([
                RepeatableEntry::make('obligation_rows')->hiddenLabel()->state(fn () => $contract->obligations()->get())->placeholder(__('Tidak ada kewajiban yang dicatat.'))
                    ->table([TableColumn::make(__('Kewajiban')), TableColumn::make(__('Batas waktu')), TableColumn::make(__('Status'))])
                    ->schema([
                        TextEntry::make('description')->label(__('Kewajiban')), TextEntry::make('due_at')->label(__('Batas waktu'))->date('d/m/Y', 'UTC')->placeholder('-'),
                        TextEntry::make('state')->label(__('Status'))->badge()->state(fn (ContractObligation $record): string => $record->completed_at !== null ? __('Terpenuhi') : ($record->isOverdue() ? __('Terlambat') : __('Belum')))
                            ->color(fn (ContractObligation $record): string => $record->completed_at !== null ? 'success' : ($record->isOverdue() ? 'danger' : 'gray')),
                    ]),
            ]),
            Section::make(__('Addendum'))->schema([
                RepeatableEntry::make('amendment_rows')->hiddenLabel()->state(fn () => $contract->amendments()->with('files')->where('status', AmendmentStatus::Approved)->get())->placeholder(__('Belum ada addendum.'))
                    ->table([TableColumn::make(__('Nomor')), TableColumn::make(__('Selisih nilai')), TableColumn::make(__('Akhir baru'))->width('7.5rem'), TableColumn::make(__('Berkas'))])
                    ->schema([
                        TextEntry::make('number')->label(__('Nomor')), Display::moneyEntry('value_change', __('Perubahan nilai')), TextEntry::make('new_ends_at')->label(__('Tanggal akhir baru'))->date('d/m/Y', 'UTC')->placeholder('-'),
                        Display::files('file_links', fn (ContractAmendment $record) => $record->files),
                    ]),
            ]),
        ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListContracts::route('/'), 'view' => ViewContract::route('/{record}')];
    }
}
