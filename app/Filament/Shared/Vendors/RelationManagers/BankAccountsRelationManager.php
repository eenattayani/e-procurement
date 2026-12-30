<?php

namespace App\Filament\Shared\Vendors\RelationManagers;

use App\Domain\Vendor\Actions\ReviewVendorBankAccount;
use App\Domain\Vendor\Actions\SubmitVendorBankAccount;
use App\Domain\Vendor\Enums\ReviewStatus;
use App\Domain\Vendor\Enums\VendorStatus;
use App\Domain\Vendor\Models\VendorBankAccount;
use App\Filament\Shared\Vendors\VendorForm;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;

class BankAccountsRelationManager extends VendorRelationManager
{
    protected static string $relationship = 'bankAccounts';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('Rekening bank');
    }

    public function table(Table $table): Table
    {
        return $table
            ->modelLabel(__('rekening'))
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['file', 'submittedBy', 'verifier']))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('bank_name')->label(__('Bank'))->description(fn (VendorBankAccount $record): ?string => $record->branch),
                TextColumn::make('number')->label(__('Nomor rekening'))
                    ->state(fn (VendorBankAccount $record): string => $this->canSee($record) ? $record->account_number : $record->maskedNumber()),
                TextColumn::make('account_holder')->label(__('Pemilik rekening')),
                TextColumn::make('status')->label(__('Status'))->badge()
                    ->formatStateUsing(fn (ReviewStatus $state): string => $state->label())->color(fn (ReviewStatus $state): string => $state->color()),
                TextColumn::make('note')->label(__('Catatan'))->placeholder('-')->wrap(),
                TextColumn::make('submittedBy.name')->label(__('Diajukan oleh')),
                TextColumn::make('verifier.name')->label(__('Diperiksa oleh'))->placeholder('-')->visible(! $this->isPortal()),
            ])
            ->headerActions([
                Action::make('submit')->label(__('Ajukan rekening'))->icon(Heroicon::OutlinedPlus)
                    ->visible(fn (): bool => $this->canChange())
                    ->modalDescription(__('Rekening baru diperiksa Finance. Rekening lama tetap dipakai sampai yang baru diverifikasi.'))
                    ->schema([
                        TextInput::make('bank_name')->label(__('Nama bank'))->required()->maxLength(100),
                        TextInput::make('branch')->label(__('Cabang'))->maxLength(100),
                        TextInput::make('account_number')->label(__('Nomor rekening'))->required()->maxLength(30)->autocomplete(false),
                        TextInput::make('account_holder')->label(__('Nama pemilik rekening'))->required()->maxLength(150),
                        VendorForm::upload(__('Bukti rekening'))->hint(__('Halaman depan buku tabungan atau surat bank')),
                    ])
                    ->action(function (array $data): void {
                        self::runInModal(fn () => app(SubmitVendorBankAccount::class)->execute($this->actor(), $this->vendor(), $data));
                        Notification::make()->success()->title(__('Rekening diajukan'))->send();
                    }),
            ])
            ->recordActions([
                Action::make('download')->label(__('Bukti'))->icon(Heroicon::OutlinedArrowDownTray)->color('gray')
                    ->url(fn (VendorBankAccount $record): ?string => $record->file?->url())->openUrlInNewTab()
                    ->visible(fn (VendorBankAccount $record): bool => $record->file !== null && $this->canSee($record)),
                Action::make('approve')->label(__('Verifikasi'))->icon(Heroicon::OutlinedCheck)->color('success')
                    ->visible(fn (VendorBankAccount $record): bool => $this->canReview($record))
                    ->requiresConfirmation()
                    ->modalDescription(fn (VendorBankAccount $record): string => __('Rekening :number atas nama :holder akan menjadi rekening pembayaran. Rekening lama tidak dipakai lagi.', [
                        'number' => $record->bank_name.' '.$record->account_number, 'holder' => $record->account_holder,
                    ]))
                    ->action(function (VendorBankAccount $record): void {
                        self::runInModal(fn () => app(ReviewVendorBankAccount::class)->execute($this->staff(), $record, true));
                        Notification::make()->success()->title(__('Rekening diverifikasi'))->send();
                    }),
                Action::make('reject')->label(__('Tolak'))->icon(Heroicon::OutlinedXMark)->color('danger')
                    ->visible(fn (VendorBankAccount $record): bool => $this->canReview($record))
                    ->schema([Textarea::make('note')->label(__('Catatan untuk vendor'))->required()->maxLength(1000)])
                    ->action(function (VendorBankAccount $record, array $data): void {
                        self::runInModal(fn () => app(ReviewVendorBankAccount::class)->execute($this->staff(), $record, false, $data['note']));
                        Notification::make()->success()->title(__('Rekening ditolak'))->send();
                    }),
            ])
            ->emptyStateHeading(__('Belum ada rekening bank'));
    }

    private function canSee(VendorBankAccount $account): bool
    {
        return Gate::forUser($this->actor())->allows('view', $account);
    }

    private function canReview(VendorBankAccount $account): bool
    {
        return $account->status === ReviewStatus::Pending
            && in_array($this->vendor()->status, [VendorStatus::Verification, VendorStatus::Active, VendorStatus::Inactive], true)
            && Gate::forUser($this->actor())->allows('review', $account);
    }
}
