<?php

namespace App\Filament\Admin\Resources\Vendors\Pages;

use App\Domain\Vendor\Actions\ActivateVendor;
use App\Domain\Vendor\Actions\DeactivateVendor;
use App\Domain\Vendor\Actions\ProposeVendorBlacklist;
use App\Domain\Vendor\Actions\RequestVendorRevision;
use App\Domain\Vendor\Actions\SetVendorAvl;
use App\Domain\Vendor\Actions\SubmitVendorForVerification;
use App\Domain\Vendor\Enums\VendorStatus;
use App\Domain\Vendor\Models\Vendor;
use App\Domain\Vendor\Models\VendorDocument;
use App\Filament\Admin\Resources\Vendors\VendorResource;
use App\Filament\Concerns\RunsActions;
use App\Filament\Shared\Vendors\RefreshesVendor;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;

class ViewVendor extends ViewRecord
{
    use RefreshesVendor;
    use RunsActions;

    protected static string $resource = VendorResource::class;

    public function getTitle(): string|Htmlable
    {
        return $this->getRecordTitle();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('submit')->label(__('Ajukan verifikasi'))->authorize('update')
                ->visible(fn (Vendor $record): bool => $record->status->isDraft())
                ->requiresConfirmation()
                ->modalDescription(__('Petugas lain akan memeriksa dan mengaktifkan vendor ini.'))
                ->action(fn (Vendor $record) => $this->perform(fn () => app(SubmitVendorForVerification::class)->execute(auth()->user(), $record), __('Vendor diajukan'))),
            Action::make('activate')->label(__('Aktifkan'))->color('success')->authorize('verify')
                ->visible(fn (Vendor $record): bool => in_array($record->status, [VendorStatus::Verification, VendorStatus::Inactive], true))
                ->requiresConfirmation()
                ->modalDescription(__('Vendor aktif dapat diundang dan menerima PO.'))
                ->action(fn (Vendor $record) => $this->perform(fn () => app(ActivateVendor::class)->execute(auth()->user(), $record), __('Vendor diaktifkan'))),
            Action::make('requestRevision')->label(__('Minta perbaikan'))->color('warning')->authorize('verify')
                ->visible(fn (Vendor $record): bool => $record->status === VendorStatus::Verification)
                ->schema([Textarea::make('note')->label(__('Catatan untuk vendor'))->required()->maxLength(1000)])
                ->action(fn (Vendor $record, array $data) => $this->perform(fn () => app(RequestVendorRevision::class)->execute(auth()->user(), $record, $data['note']), __('Permintaan perbaikan dikirim'))),
            EditAction::make(),
            ActionGroup::make([
                Action::make('addToAvl')->label(__('Masukkan ke AVL'))->authorize('verify')
                    ->visible(fn (Vendor $record): bool => $record->status === VendorStatus::Active && ! $record->is_avl)
                    ->requiresConfirmation()
                    ->action(fn (Vendor $record) => $this->perform(fn () => app(SetVendorAvl::class)->execute(auth()->user(), $record, true), __('Vendor masuk AVL'))),
                Action::make('removeFromAvl')->label(__('Keluarkan dari AVL'))->authorize('verify')
                    ->visible(fn (Vendor $record): bool => $record->is_avl)
                    ->requiresConfirmation()
                    ->action(fn (Vendor $record) => $this->perform(fn () => app(SetVendorAvl::class)->execute(auth()->user(), $record, false), __('Vendor keluar dari AVL'))),
                Action::make('deactivate')->label(__('Nonaktifkan'))->color('danger')->authorize('restrict')
                    ->visible(fn (Vendor $record): bool => $record->status === VendorStatus::Active)
                    ->modalDescription(__('Vendor tidak dapat diundang atau menerima PO baru. Alasan dikirim ke vendor.'))
                    ->schema([Textarea::make('reason')->label(__('Alasan'))->required()->maxLength(1000)])
                    ->action(fn (Vendor $record, array $data) => $this->perform(fn () => app(DeactivateVendor::class)->execute(auth()->user(), $record, $data['reason']), __('Vendor dinonaktifkan'))),
                Action::make('proposeBlacklist')->label(__('Usulkan blacklist'))->color('danger')->authorize('restrict')
                    ->visible(fn (Vendor $record): bool => in_array(VendorStatus::Blacklisted, $record->status->allowedTransitions(), true))
                    ->modalDescription(__('Usulan belum mengubah status vendor. Blacklist baru berlaku setelah disetujui.'))
                    ->schema([
                        Textarea::make('reason')->label(__('Alasan'))->required()->maxLength(2000),
                        DatePicker::make('starts_at')->label(__('Mulai berlaku'))->default(VendorDocument::today())->minDate(VendorDocument::today())->required(),
                        DatePicker::make('ends_at')->label(__('Berlaku sampai'))->afterOrEqual('starts_at')->helperText(__('Kosongkan bila tanpa batas waktu.')),
                    ])
                    ->action(fn (Vendor $record, array $data) => $this->perform(fn () => app(ProposeVendorBlacklist::class)->execute(auth()->user(), $record, $data), __('Usulan blacklist dicatat'))),
            ])->label(__('Lainnya'))->button()->color('gray'),
        ];
    }

    /**
     * Halaman dimuat ulang agar tab dan tombol mengikuti status terbaru.
     *
     * @param  Closure(): Model  $callback
     */
    private function perform(Closure $callback, string $message): void
    {
        self::runInModal($callback);

        Notification::make()->success()->title($message)->send();
        $this->redirect(VendorResource::getUrl('view', ['record' => $this->getRecord()]));
    }
}
