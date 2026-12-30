<?php

namespace App\Filament\Admin\Resources\Vendors\RelationManagers;

use App\Domain\Vendor\Actions\CancelVendorBlacklist;
use App\Domain\Vendor\Actions\LiftVendorBlacklist;
use App\Domain\Vendor\Enums\BlacklistStatus;
use App\Domain\Vendor\Models\VendorBlacklist;
use App\Filament\Admin\Resources\Approvals\ApprovalResource;
use App\Filament\Shared\Display;
use App\Filament\Shared\Vendors\RelationManagers\VendorRelationManager;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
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
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['proposer', 'approver', 'approvalRequests']))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('reason')->label(__('Alasan'))->wrap(),
                TextColumn::make('starts_at')->label(__('Mulai'))->date('d/m/Y', 'UTC'),
                TextColumn::make('ends_at')->label(__('Sampai'))->date('d/m/Y', 'UTC')->placeholder(__('Tanpa batas')),
                Display::badgeColumn('status'),
                TextColumn::make('proposer.name')->label(__('Diusulkan oleh')),
                TextColumn::make('approver.name')->label(__('Disetujui oleh'))->placeholder('-'),
            ])
            ->recordActions([
                Action::make('approval')->label(__('Lihat persetujuan'))->color('gray')
                    ->visible(fn (VendorBlacklist $record): bool => $record->approvalRequests->isNotEmpty() && Gate::allows('view', $record->approvalRequests->last()))
                    ->url(fn (VendorBlacklist $record): string => ApprovalResource::getUrl('view', ['record' => $record->approvalRequests->last()])),
                Action::make('lift')->label(__('Cabut blacklist'))->color('danger')
                    ->visible(fn (VendorBlacklist $record): bool => Gate::allows('lift', $record))
                    ->modalDescription(__('Vendor menjadi nonaktif dan perlu diperiksa sebelum diaktifkan kembali.'))
                    ->schema([Textarea::make('reason')->label(__('Alasan'))->required()->maxLength(1000)])
                    ->action(function (VendorBlacklist $record, array $data): void {
                        $this->change(fn () => app(LiftVendorBlacklist::class)->execute($this->staff(), $record, $data['reason']));
                        Notification::make()->success()->title(__('Blacklist dicabut'))->send();
                    }),
                Action::make('cancel')->label(__('Batalkan usulan'))->color('danger')->requiresConfirmation()
                    ->visible(fn (VendorBlacklist $record): bool => $record->status === BlacklistStatus::Proposed && Gate::allows('update', $record))
                    ->action(function (VendorBlacklist $record): void {
                        $this->change(fn () => app(CancelVendorBlacklist::class)->execute($this->staff(), $record));
                        Notification::make()->success()->title(__('Usulan dibatalkan'))->send();
                    }),
            ])
            ->emptyStateHeading(__('Belum ada usulan blacklist'));
    }
}
