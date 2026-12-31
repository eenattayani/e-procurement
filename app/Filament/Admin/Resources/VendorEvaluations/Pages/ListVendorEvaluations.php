<?php

namespace App\Filament\Admin\Resources\VendorEvaluations\Pages;

use App\Domain\Performance\Actions\CreateVendorEvaluations;
use App\Domain\Performance\EvaluationPeriod;
use App\Domain\Performance\Models\VendorEvaluation;
use App\Domain\Vendor\Models\Vendor;
use App\Filament\Admin\Resources\VendorEvaluations\VendorEvaluationResource;
use App\Filament\Concerns\RunsActions;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\Facades\Gate;

class ListVendorEvaluations extends ListRecords
{
    use RunsActions;

    protected static string $resource = VendorEvaluationResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('generate')->label(__('Buat penilaian'))->visible(fn (): bool => Gate::allows('create', VendorEvaluation::class))
                ->modalDescription(__('Draft dibuat untuk vendor yang memiliki PO atau pengiriman pada periode itu. Yang sudah dinilai dilewati.'))
                ->modalSubmitActionLabel(__('Buat'))
                ->schema([
                    Select::make('period')->label(__('Periode'))->options(EvaluationPeriod::options())->default(array_key_first(EvaluationPeriod::options()))->required()->selectablePlaceholder(false),
                    Select::make('vendor_id')->label(__('Vendor'))->placeholder(__('Semua vendor yang bertransaksi'))->searchable()
                        ->getSearchResultsUsing(fn (string $search): array => Vendor::query()->where('name', 'like', '%'.addcslashes($search, '%_\\').'%')->orderBy('name')->limit(50)->pluck('name', 'id')->all())
                        ->getOptionLabelUsing(fn (mixed $value): ?string => Vendor::query()->find($value)?->name),
                ])
                ->action(function (array $data): void {
                    $created = self::runInModal(fn () => app(CreateVendorEvaluations::class)->execute(auth()->user(), $data));
                    Notification::make()->success()->title(__(':count penilaian dibuat', ['count' => $created->count()]))->send();
                }),
        ];
    }
}
