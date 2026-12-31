<?php

namespace App\Filament\Admin\Resources\DataImports\Pages;

use App\Domain\Installation\Actions\CancelImport;
use App\Domain\Installation\Actions\StartImport;
use App\Domain\Installation\Enums\ImportType;
use App\Domain\Installation\Imports\ImportSheet;
use App\Filament\Admin\Resources\DataImports\DataImportResource;
use App\Filament\Concerns\RunsActions;
use App\Filament\Shared\ExcelDownload;
use App\Support\Imports\ImportBatch;
use App\Support\Imports\ImportStatus;
use Closure;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ViewDataImport extends ViewRecord
{
    use RunsActions;

    protected static string $resource = DataImportResource::class;

    public function getTitle(): string|Htmlable
    {
        return __('Impor :type', ['type' => ImportType::from($this->batch()->type)->label()]);
    }

    public function content(Schema $schema): Schema
    {
        // Halaman memantau sendiri selama impor berjalan di antrean.
        return parent::content($schema)->extraAttributes(fn (): array => $this->batch()->refresh()->status === ImportStatus::Queued ? ['wire:poll.5s' => ''] : []);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('start')->label(__('Impor'))->authorize('update')->requiresConfirmation()
                ->visible(fn (ImportBatch $record): bool => $record->status === ImportStatus::Preview && $record->success > 0)
                ->modalDescription(fn (ImportBatch $record): string => trim(__(':count baris akan disimpan.', ['count' => $record->success])
                    .($record->failed > 0 ? ' '.__(':count baris yang salah dilewati.', ['count' => $record->failed]) : '')
                    .(in_array($record->type, [ImportType::Users->value, ImportType::Vendors->value], true) ? ' '.__('Undangan akun langsung dikirim lewat email.') : '')))
                ->action(fn (ImportBatch $record) => $this->perform(fn () => app(StartImport::class)->execute(auth()->user(), $record), __('Impor dimulai'))),
            Action::make('resume')->label(__('Lanjutkan'))->authorize('update')->requiresConfirmation()
                ->visible(fn (ImportBatch $record): bool => $record->status === ImportStatus::Failed)
                ->modalDescription(__('Impor dilanjutkan dari baris yang belum diproses.'))
                ->action(fn (ImportBatch $record) => $this->perform(fn () => app(StartImport::class)->execute(auth()->user(), $record), __('Impor dilanjutkan'))),
            Action::make('failures')->label(__('Unduh baris gagal'))->icon(Heroicon::OutlinedArrowDownTray)->color('gray')
                ->visible(fn (ImportBatch $record): bool => $record->failed > 0 && $record->status !== ImportStatus::Cancelled)
                ->action(fn (ImportBatch $record): StreamedResponse => ExcelDownload::make(app(ImportSheet::class)->failures($record), "baris-gagal-{$record->type}-{$record->id}.xlsx")),
            Action::make('cancel')->label(__('Batalkan'))->color('danger')->authorize('update')->requiresConfirmation()
                ->visible(fn (ImportBatch $record): bool => $record->status === ImportStatus::Preview)
                ->modalDescription(__('Berkas dan hasil pemeriksaannya dihapus. Tidak ada data yang berubah.'))
                ->action(fn (ImportBatch $record) => $this->perform(fn () => app(CancelImport::class)->execute(auth()->user(), $record), __('Impor dibatalkan'))),
        ];
    }

    private function batch(): ImportBatch
    {
        /** @var ImportBatch */
        return $this->getRecord();
    }

    /** @param Closure(): mixed $callback */
    private function perform(Closure $callback, string $message): void
    {
        self::runInModal($callback);
        Notification::make()->success()->title($message)->send();
        $this->redirect(DataImportResource::getUrl('view', ['record' => $this->getRecord()]));
    }
}
