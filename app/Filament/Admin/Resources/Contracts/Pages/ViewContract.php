<?php

namespace App\Filament\Admin\Resources\Contracts\Pages;

use App\Domain\Approval\Enums\ApprovalStatus;
use App\Domain\Approval\Models\ApprovalRequest;
use App\Domain\Contract\Actions\CancelContract;
use App\Domain\Contract\Actions\CompleteContract;
use App\Domain\Contract\Actions\CompleteObligation;
use App\Domain\Contract\Actions\RecordContractGuarantee;
use App\Domain\Contract\Actions\SettleContractGuarantee;
use App\Domain\Contract\Actions\SubmitContract;
use App\Domain\Contract\Actions\SubmitContractAmendment;
use App\Domain\Contract\Actions\TerminateContract;
use App\Domain\Contract\Enums\ContractStatus;
use App\Domain\Contract\Models\Contract;
use App\Domain\Ordering\Models\PurchaseOrder;
use App\Domain\Tendering\Enums\GuaranteeStatus;
use App\Domain\Tendering\Models\Guarantee;
use App\Filament\Admin\Approvals\DecidesApprovals;
use App\Filament\Admin\Resources\Contracts\ContractResource;
use App\Filament\Admin\Resources\PurchaseOrders\PurchaseOrderResource;
use App\Filament\Shared\Fields\MoneyInput;
use App\Filament\Shared\Vendors\VendorForm;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Support\Facades\Gate;

class ViewContract extends ViewRecord
{
    use DecidesApprovals;

    protected static string $resource = ContractResource::class;

    protected function getHeaderActions(): array
    {
        $isRunning = fn (Contract $record): bool => $record->status->isRunning();

        return [
            ...$this->decisionActions(),
            Action::make('submit')->label(__('Ajukan'))->authorize('update')->requiresConfirmation()
                ->modalDescription(__('Kontrak tidak dapat diubah setelah diajukan, kecuali penyetuju meminta revisi.'))
                ->action(fn (Contract $record) => $this->perform($record, fn () => app(SubmitContract::class)->execute(auth()->user(), $record), __('Kontrak diajukan'))),
            EditAction::make(),
            Action::make('order')->label(__('Buat PO'))->visible(fn (Contract $record): bool => $record->status === ContractStatus::Active && $record->award_id !== null && Gate::allows('create', PurchaseOrder::class))
                ->url(fn (Contract $record): string => PurchaseOrderResource::getUrl('create', ['award' => $record->award_id])),
            Action::make('amend')->label(__('Ajukan addendum'))->authorize('manage')->visible(fn (Contract $record): bool => $isRunning($record) && $record->openAmendment() === null)
                ->modalDescription(__('Kontrak baru berubah setelah addendum disetujui.'))
                ->schema([
                    Select::make('direction')->label(__('Perubahan nilai'))->options(['none' => __('Tidak berubah'), 'add' => __('Tambah nilai'), 'subtract' => __('Kurangi nilai')])->default('none')->required()->live(),
                    MoneyInput::make('amount')->label(__('Besar perubahan'))->required()->visible(fn (Get $get): bool => $get('direction') !== 'none'),
                    DatePicker::make('new_ends_at')->label(__('Tanggal akhir baru'))->helperText(__('Kosongkan bila masa berlaku tidak berubah.')),
                    Textarea::make('reason')->label(__('Alasan'))->required()->maxLength(1000),
                    VendorForm::upload(__('Dokumen addendum')),
                ])
                ->action(fn (Contract $record, array $data) => $this->perform($record, fn () => app(SubmitContractAmendment::class)->execute(auth()->user(), $record, [
                    ...$data, 'value_change' => $data['direction'] === 'none' ? '0' : ($data['direction'] === 'subtract' ? '-' : '').$data['amount'],
                ]), __('Addendum diajukan'))),
            ActionGroup::make([
                Action::make('obligation')->label(__('Tandai kewajiban terpenuhi'))->authorize('manage')->visible(fn (Contract $record): bool => $isRunning($record) && $record->obligations()->whereNull('completed_at')->exists())
                    ->schema([
                        Select::make('obligation_id')->label(__('Kewajiban'))->required()->options(fn (Contract $record): array => $record->obligations()->whereNull('completed_at')->pluck('description', 'id')->all()),
                        Textarea::make('note')->label(__('Catatan'))->maxLength(1000),
                    ])
                    ->action(fn (Contract $record, array $data) => $this->perform($record, fn () => app(CompleteObligation::class)->execute(auth()->user(), $record->obligations()->findOrFail($data['obligation_id']), $data['note'] ?? null), __('Kewajiban ditandai terpenuhi'))),
                Action::make('guarantee')->label(__('Catat jaminan pelaksanaan'))->authorize('manage')->visible(fn (Contract $record): bool => $isRunning($record) || in_array($record->status, [ContractStatus::Draft, ContractStatus::PendingApproval], true))
                    ->schema([
                        TextInput::make('issuer')->label(__('Penerbit'))->helperText(__('Bank atau perusahaan penjaminan.'))->required()->maxLength(255),
                        TextInput::make('number')->label(__('Nomor jaminan'))->required()->maxLength(100),
                        MoneyInput::make('amount')->label(__('Nilai'))->required(), DatePicker::make('valid_until')->label(__('Berlaku sampai'))->required(), VendorForm::upload(__('Berkas'))->required(false),
                    ])
                    ->action(fn (Contract $record, array $data) => $this->perform($record, fn () => app(RecordContractGuarantee::class)->execute(auth()->user(), $record, $data), __('Jaminan dicatat'))),
                Action::make('settle')->label(__('Selesaikan jaminan'))->authorize('manage')->visible(fn (Contract $record): bool => $record->guarantees()->where('status', GuaranteeStatus::Active)->exists())
                    ->modalDescription(__('Pilihan ini tidak dapat diubah.'))
                    ->schema([
                        Select::make('guarantee_id')->label(__('Jaminan'))->required()->options(fn (Contract $record): array => $record->guarantees()->where('status', GuaranteeStatus::Active)->get()->toBase()->mapWithKeys(fn (Guarantee $guarantee): array => [$guarantee->id => "{$guarantee->issuer} {$guarantee->number}"])->all()),
                        Select::make('status')->label(__('Status'))->required()->live()->options([GuaranteeStatus::Returned->value => __('Dikembalikan ke vendor'), GuaranteeStatus::Claimed->value => __('Dicairkan')]),
                        Textarea::make('note')->label(__('Catatan'))->required(fn (Get $get): bool => $get('status') === GuaranteeStatus::Claimed->value)->maxLength(1000),
                    ])
                    ->action(fn (Contract $record, array $data) => $this->perform($record, fn () => app(SettleContractGuarantee::class)->execute(auth()->user(), $record, $record->guarantees()->findOrFail($data['guarantee_id']), $data), __('Jaminan diperbarui'))),
                Action::make('complete')->label(__('Selesaikan kontrak'))->authorize('manage')->visible($isRunning)->requiresConfirmation()
                    ->modalDescription(__('Semua PO harus sudah ditutup dan semua kewajiban vendor terpenuhi.'))
                    ->action(fn (Contract $record) => $this->perform($record, fn () => app(CompleteContract::class)->execute(auth()->user(), $record), __('Kontrak selesai'))),
                Action::make('terminate')->label(__('Hentikan kontrak'))->color('danger')->authorize('terminate')->visible($isRunning)
                    ->modalDescription(__('Vendor diberi tahu dan PO baru ditolak. PO yang sudah berjalan tidak ikut dibatalkan.'))
                    ->schema([Textarea::make('reason')->label(__('Alasan penghentian'))->required()->maxLength(1000)])
                    ->action(fn (Contract $record, array $data) => $this->perform($record, fn () => app(TerminateContract::class)->execute(auth()->user(), $record, $data['reason']), __('Kontrak dihentikan'))),
                Action::make('cancel')->label(__('Batalkan draft'))->color('danger')->authorize('manage')->visible(fn (Contract $record): bool => $record->status === ContractStatus::Draft)
                    ->schema([Textarea::make('reason')->label(__('Alasan'))->required()->maxLength(1000)])
                    ->action(fn (Contract $record, array $data) => $this->perform($record, fn () => app(CancelContract::class)->execute(auth()->user(), $record, $data['reason']), __('Kontrak dibatalkan'))),
            ])->label(__('Lainnya'))->button()->color('gray'),
        ];
    }

    protected function decidableRequest(): ?ApprovalRequest
    {
        /** @var Contract $contract */
        $contract = $this->getRecord();

        return $contract->approvalRequests()->where('status', ApprovalStatus::Pending)->first();
    }

    /** @param Closure(): mixed $callback */
    private function perform(Contract $contract, Closure $callback, string $message): void
    {
        self::runInModal($callback);
        Notification::make()->success()->title($message)->send();
        $this->redirect(ContractResource::getUrl('view', ['record' => $contract]));
    }
}
