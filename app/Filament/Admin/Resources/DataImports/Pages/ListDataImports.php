<?php

namespace App\Filament\Admin\Resources\DataImports\Pages;

use App\Domain\Installation\Actions\PreviewImport;
use App\Domain\Installation\Enums\ImportType;
use App\Domain\Installation\Imports\ImportSheet;
use App\Filament\Admin\Resources\DataImports\DataImportResource;
use App\Filament\Concerns\RunsActions;
use App\Filament\Shared\ExcelDownload;
use App\Support\Files\FileType;
use App\Support\Settings\Settings;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ListDataImports extends ListRecords
{
    use RunsActions;

    protected static string $resource = DataImportResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('upload')->label(__('Unggah Excel'))->icon(Heroicon::OutlinedArrowUpTray)
                ->modalDescription(__('Data diperiksa dan ditampilkan dulu. Belum ada yang disimpan sampai Anda memilih Impor.'))
                ->modalSubmitActionLabel(__('Periksa berkas'))
                ->schema([
                    $this->typeField(),
                    FileUpload::make('file')->label(__('Berkas Excel'))->required()->storeFiles(false)
                        ->acceptedFileTypes([FileType::Xlsx->mime()])->maxSize(app(Settings::class)->integer('files.max_upload_mb') * 1024),
                ])
                ->action(function (array $data): void {
                    $batch = self::runInModal(fn () => app(PreviewImport::class)->execute(auth()->user(), ImportType::from($data['type']), $data['file']));
                    $this->redirect(DataImportResource::getUrl('view', ['record' => $batch]));
                }),
            Action::make('template')->label(__('Unduh template'))->icon(Heroicon::OutlinedArrowDownTray)->color('gray')
                ->modalSubmitActionLabel(__('Unduh'))
                ->schema([$this->typeField()])
                ->action(fn (array $data): StreamedResponse => ExcelDownload::make(app(ImportSheet::class)->template(ImportType::from($data['type'])), "template-{$data['type']}.xlsx")),
        ];
    }

    private function typeField(): Select
    {
        $options = ImportType::optionsFor(auth()->user());

        return Select::make('type')->label(__('Jenis data'))->options($options)->required()->selectablePlaceholder(false)->default(array_key_first($options))->live()
            ->helperText(fn (?string $state): ?string => $state === null ? null : __('Maksimal :max baris per berkas.', ['max' => ImportType::from($state)->maxRows()]));
    }
}
