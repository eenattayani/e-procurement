<?php

namespace App\Filament\Admin\Pages;

use App\Domain\Reporting\Enums\ExportFormat;
use App\Domain\Reporting\Enums\ExportStatus;
use App\Domain\Reporting\Models\ReportExport;
use App\Filament\Admin\NavigationGroup;
use App\Filament\Shared\Display;
use App\Support\Settings\Settings;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use UnitEnum;

/** Hasil ekspor milik pengguna yang masuk. */
class ReportExports extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowDownTray;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Reports;

    protected static ?int $navigationSort = 2;

    protected static ?string $slug = 'report-exports';

    public static function canAccess(): bool
    {
        return Gate::allows('viewAny', ReportExport::class);
    }

    public static function getNavigationLabel(): string
    {
        return __('Ekspor saya');
    }

    public function getTitle(): string|Htmlable
    {
        return __('Ekspor saya');
    }

    public function getSubheading(): string
    {
        return __('Berkas hanya dapat diunduh oleh Anda dan dihapus setelah :days hari.', ['days' => app(Settings::class)->integer('reports.retention_days')]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedTable::make()]);
    }

    public function table(Table $table): Table
    {
        $query = fn (): Builder => ReportExport::query()->where('user_id', auth()->id())->with('file');

        return $table
            ->query($query)
            ->defaultSort('id', 'desc')
            ->poll(fn (): ?string => $query()->where('status', ExportStatus::Queued)->exists() ? '10s' : null)
            ->columns([
                TextColumn::make('report')->label(__('Laporan'))->state(fn (ReportExport $record): string => $record->label())
                    ->description(fn (ReportExport $record): string => implode(', ', array_map(fn (string $label, string $value): string => "{$label}: {$value}", array_keys($record->filter()->describe()), $record->filter()->describe())))->wrap(),
                TextColumn::make('format')->label(__('Format'))->formatStateUsing(fn (ExportFormat $state): string => $state->label()),
                Display::badgeColumn('status')->tooltip(fn (ReportExport $record): ?string => $record->error),
                TextColumn::make('row_count')->label(__('Baris'))->alignEnd()->placeholder('-')->formatStateUsing(fn (int $state): string => number_format($state, 0, ',', '.')),
                TextColumn::make('created_at')->label(__('Dibuat'))->dateTime('d/m/Y H:i')->sortable(),
            ])
            ->recordActions([
                Action::make('download')->label(__('Unduh'))->icon(Heroicon::OutlinedArrowDownTray)
                    ->visible(fn (ReportExport $record): bool => $record->file !== null && Gate::allows('view', $record))
                    ->url(fn (ReportExport $record): ?string => $record->file?->url()),
            ])
            ->emptyStateHeading(__('Belum ada ekspor'))
            ->emptyStateDescription(__('Buka salah satu laporan, lalu pilih Ekspor.'));
    }
}
