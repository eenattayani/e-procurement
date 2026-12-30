<?php

namespace App\Filament\Admin\Resources\Vendors\RelationManagers;

use App\Domain\Vendor\Actions\CancelVendorBlacklist;
use App\Domain\Vendor\Enums\BlacklistStatus;
use App\Domain\Vendor\Models\VendorBlacklist;
use App\Filament\Shared\Vendors\RelationManagers\VendorRelationManager;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;

class BlacklistsRelationManager extends VendorRelationManager
{
    protected static string $relationship = 'blacklists';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('Blacklist');
    }

    public function table(Table $table): Table
    {
        return $table
            ->modelLabel(__('usulan blacklist'))
            ->modifyQueryUsing(fn (Builder $query) => $query->with('proposer'))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('reason')->label(__('Alasan'))->wrap(),
                TextColumn::make('starts_at')->label(__('Mulai'))->date('d/m/Y', 'UTC'),
                TextColumn::make('ends_at')->label(__('Sampai'))->date('d/m/Y', 'UTC')->placeholder(__('Tanpa batas')),
                TextColumn::make('status')->label(__('Status'))->badge()
                    ->formatStateUsing(fn (BlacklistStatus $state): string => $state->label())->color(fn (BlacklistStatus $state): string => $state->color()),
                TextColumn::make('proposer.name')->label(__('Diusulkan oleh')),
            ])
            ->recordActions([
                Action::make('cancel')->label(__('Batalkan usulan'))->color('danger')->requiresConfirmation()
                    ->visible(fn (VendorBlacklist $record): bool => $record->status === BlacklistStatus::Proposed && Gate::allows('update', $record))
                    ->action(function (VendorBlacklist $record): void {
                        self::runInModal(fn () => app(CancelVendorBlacklist::class)->execute($this->staff(), $record));
                        Notification::make()->success()->title(__('Usulan dibatalkan'))->send();
                    }),
            ])
            ->emptyStateHeading(__('Belum ada usulan blacklist'));
    }
}
