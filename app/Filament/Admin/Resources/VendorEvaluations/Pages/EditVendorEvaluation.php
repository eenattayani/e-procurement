<?php

namespace App\Filament\Admin\Resources\VendorEvaluations\Pages;

use App\Domain\Performance\Actions\SaveVendorEvaluation;
use App\Domain\Performance\Models\VendorEvaluation;
use App\Domain\Performance\Models\VendorEvaluationScore;
use App\Filament\Admin\Resources\VendorEvaluations\VendorEvaluationResource;
use App\Filament\Concerns\RunsActions;
use App\Support\Money\Quantity;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class EditVendorEvaluation extends EditRecord
{
    use RunsActions;

    protected static string $resource = VendorEvaluationResource::class;

    public function getTitle(): string|Htmlable
    {
        /** @var VendorEvaluation $evaluation */
        $evaluation = $this->getRecord();

        return __('Nilai :subject', ['subject' => $evaluation->approvalSubject()]);
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        /** @var VendorEvaluation $evaluation */
        $evaluation = $this->getRecord();

        return [...$data, 'scores' => $evaluation->scores()->get()->map(fn (VendorEvaluationScore $row): array => [
            'id' => $row->id, 'name' => __(':name (bobot :weight%)', ['name' => $row->name, 'weight' => Quantity::format($row->weight)]),
            'suggestion' => $row->suggested_score === null ? null : Quantity::score($row->suggested_score), 'basis' => $row->suggestion_basis,
            'score' => $row->score === null ? null : Quantity::trim($row->score), 'note' => $row->note,
        ])->all()];
    }

    /** @param VendorEvaluation $record */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $scores = array_column($data['scores'], null, 'id');

        try {
            return $this->runAction(fn (): Model => app(SaveVendorEvaluation::class)->execute(auth()->user(), $record, [...$data, 'scores' => $scores]));
        } catch (ValidationException $exception) {
            // Kunci galat memakai ID baris nilai, sedangkan formulir memakai kunci repeater.
            throw ValidationException::withMessages(collect($exception->errors())->mapWithKeys(fn (array $messages, string $key): array => [$this->formKey($key) => $messages])->all());
        }
    }

    protected function getRedirectUrl(): string
    {
        return VendorEvaluationResource::getUrl('view', ['record' => $this->getRecord()]);
    }

    private function formKey(string $key): string
    {
        if (preg_match('/^data\.scores\.(\d+)\.(\w+)$/', $key, $match) === 1) {
            foreach ($this->data['scores'] ?? [] as $itemKey => $item) {
                if ((int) ($item['id'] ?? 0) === (int) $match[1]) {
                    return "data.scores.{$itemKey}.{$match[2]}";
                }
            }
        }

        return $key;
    }
}
