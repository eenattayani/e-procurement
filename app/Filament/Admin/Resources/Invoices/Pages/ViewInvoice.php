<?php

namespace App\Filament\Admin\Resources\Invoices\Pages;

use App\Domain\Approval\Models\ApprovalRequest;
use App\Domain\Invoicing\Actions\MatchInvoice;
use App\Domain\Invoicing\Actions\RecordInvoicePayment;
use App\Domain\Invoicing\Actions\RejectInvoice;
use App\Domain\Invoicing\Actions\ReturnInvoice;
use App\Domain\Invoicing\Actions\SubmitInvoiceApproval;
use App\Domain\Invoicing\Enums\InvoiceStatus;
use App\Domain\Invoicing\Models\Invoice;
use App\Domain\Master\Enums\TaxKind;
use App\Domain\Master\Models\Tax;
use App\Filament\Admin\Approvals\DecidesApprovals;
use App\Filament\Admin\Resources\Invoices\InvoiceResource;
use App\Filament\Shared\Fields\MoneyInput;
use App\Filament\Shared\Vendors\VendorForm;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;

class ViewInvoice extends ViewRecord
{
    use DecidesApprovals;

    protected static string $resource = InvoiceResource::class;

    protected function getHeaderActions(): array
    {
        $isIdle = fn (Invoice $record): bool => in_array($record->status, InvoiceStatus::inProcess(), true) && $record->pendingApproval() === null;

        return [
            ...$this->decisionActions(),
            Action::make('match')->label(fn (Invoice $record): string => $record->status === InvoiceStatus::Submitted ? __('Mulai verifikasi') : __('Cocokkan ulang'))
                ->color(fn (Invoice $record): string => $record->status === InvoiceStatus::Submitted ? 'primary' : 'gray')->authorize('verify')
                ->visible(fn (Invoice $record): bool => in_array($record->status, InvoiceStatus::inProcess(), true))->requiresConfirmation()
                ->modalDescription(fn (Invoice $record): string => $record->pendingApproval() === null ? __('Jumlah dan harga dicocokkan dengan PO dan penerimaan.') : __('Persetujuan yang sedang berjalan dibatalkan dan perlu diajukan lagi.'))
                ->action(fn (Invoice $record) => $this->perform($record, fn () => app(MatchInvoice::class)->execute(auth()->user(), $record), __('Pencocokan selesai'))),
            Action::make('submit')->label(__('Ajukan persetujuan'))->authorize('verify')->visible(fn (Invoice $record): bool => $record->status !== InvoiceStatus::Submitted && $isIdle($record))
                ->schema(fn (Invoice $record): array => [
                    Select::make('withholding_tax_id')->label(__('PPh yang dipotong'))->placeholder(__('Tanpa PPh'))->options(self::withholdings($record))->default($record->taxes()->where('kind', TaxKind::Withholding)->value('tax_id'))
                        ->helperText(__('Mengurangi nominal yang dibayar ke vendor.')),
                    Textarea::make('reason')->label(__('Alasan tetap diajukan'))->required()->maxLength(1000)->visible($record->status === InvoiceStatus::Mismatch)
                        ->helperText(__('Invoice ini tidak cocok, sehingga juga memerlukan persetujuan Procurement Manager.')),
                ])
                ->action(fn (Invoice $record, array $data) => $this->perform($record, fn () => app(SubmitInvoiceApproval::class)->execute(auth()->user(), $record, $data), __('Persetujuan diminta'))),
            Action::make('return')->label(__('Kembalikan'))->color('warning')->authorize('verify')->visible($isIdle)->modalDescription(__('Vendor dapat memperbaiki dan mengajukan lagi.'))
                ->schema([Textarea::make('reason')->label(__('Yang perlu diperbaiki'))->required()->maxLength(2000)])
                ->action(fn (Invoice $record, array $data) => $this->perform($record, fn () => app(ReturnInvoice::class)->execute(auth()->user(), $record, $data['reason']), __('Invoice dikembalikan'))),
            // Nama `reject` sudah dipakai keputusan penyetuju.
            Action::make('refuse')->label(__('Tolak invoice'))->color('danger')->authorize('verify')->visible($isIdle)->modalDescription(__('Invoice yang ditolak tidak dapat diajukan lagi. Vendor perlu membuat invoice dengan nomor baru.'))
                ->schema([Textarea::make('reason')->label(__('Alasan penolakan'))->required()->maxLength(2000)])
                ->action(fn (Invoice $record, array $data) => $this->perform($record, fn () => app(RejectInvoice::class)->execute(auth()->user(), $record, $data['reason']), __('Invoice ditolak'))),
            Action::make('pay')->label(__('Catat pembayaran'))->authorize('pay')->visible(fn (Invoice $record): bool => in_array($record->status, InvoiceStatus::payable(), true))
                ->modalDescription(fn (Invoice $record): string => __('Sisa tagihan :amount. Pembayaran yang sudah dicatat tidak dapat diubah.', ['amount' => $record->outstanding()->format()]))
                ->schema(fn (Invoice $record): array => [
                    MoneyInput::make('amount')->label(__('Nominal'))->required()->default($record->outstanding()->amount),
                    DatePicker::make('paid_at')->label(__('Tanggal bayar'))->required()->default(Invoice::today())->maxDate(Invoice::today()),
                    TextInput::make('reference')->label(__('Nomor referensi'))->required()->maxLength(100)->helperText(__('Nomor transaksi dari bank.')), VendorForm::upload(__('Bukti bayar')),
                ])
                ->action(fn (Invoice $record, array $data) => $this->perform($record, fn () => app(RecordInvoicePayment::class)->execute(auth()->user(), $record, $data), __('Pembayaran dicatat'))),
        ];
    }

    protected function decidableRequest(): ?ApprovalRequest
    {
        /** @var Invoice $invoice */
        $invoice = $this->getRecord();

        return $invoice->pendingApproval();
    }

    /** @return array<int, string> PPh yang berlaku hari ini dan yang sudah disalin dari PO */
    private static function withholdings(Invoice $invoice): array
    {
        return Tax::query()->where('kind', TaxKind::Withholding)->where(fn ($query) => $query->where(fn ($valid) => $valid->scopes(['validOn' => [Invoice::today()]])))->orderBy('name')->pluck('name', 'id')
            ->union($invoice->taxes()->where('kind', TaxKind::Withholding)->pluck('name', 'tax_id'))->all();
    }

    /** @param Closure(): mixed $callback */
    private function perform(Invoice $invoice, Closure $callback, string $message): void
    {
        self::runInModal($callback);
        Notification::make()->success()->title($message)->send();
        $this->redirect(InvoiceResource::getUrl('view', ['record' => $invoice]));
    }
}
