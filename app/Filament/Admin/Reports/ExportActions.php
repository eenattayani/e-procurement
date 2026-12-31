<?php

namespace App\Filament\Admin\Reports;

use App\Domain\Reporting\Actions\RequestReportExport;
use App\Domain\Reporting\Enums\ExportFormat;
use App\Domain\Reporting\Enums\ExportStatus;
use App\Filament\Admin\Pages\ReportExports;
use App\Filament\Concerns\RunsActions;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Livewire\Component;

/** Tombol ekspor yang sama untuk semua halaman laporan. Isinya mengikuti saringan yang sedang tampil. */
class ExportActions
{
    use RunsActions;

    /** @param Closure(): array<string, mixed> $filters */
    public static function make(string $report, Closure $filters): ActionGroup
    {
        return ActionGroup::make(array_map(
            fn (ExportFormat $format): Action => Action::make('export'.ucfirst($format->name))
                ->label(__('Ekspor :format', ['format' => $format->label()]))
                ->icon($format === ExportFormat::Excel ? Heroicon::OutlinedTableCells : Heroicon::OutlinedDocumentText)
                ->action(function (Component $livewire) use ($report, $filters, $format): void {
                    $export = self::runInModal(fn () => app(RequestReportExport::class)->execute(auth()->user(), $report, $format, $filters()));

                    if ($export->status === ExportStatus::Completed && $export->file !== null) {
                        $livewire->redirect($export->file->url());

                        return;
                    }

                    Notification::make()->info()->title(__('Ekspor sedang disiapkan'))->body(__('Datanya cukup banyak. Anda diberi tahu setelah berkasnya siap.'))
                        ->actions([Action::make('open')->label(__('Buka Ekspor saya'))->url(ReportExports::getUrl())])->send();
                }),
            ExportFormat::cases(),
        ))->label(__('Ekspor'))->icon(Heroicon::OutlinedArrowDownTray)->button();
    }
}
