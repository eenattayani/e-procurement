<?php

namespace App\Filament\Admin\Resources\ApprovalRules\Pages;

use App\Domain\Approval\Actions\SaveApprovalRule;
use App\Domain\Approval\Models\ApprovalRule;
use App\Domain\Approval\Models\ApprovalRuleStep;
use App\Filament\Admin\Resources\ApprovalRules\ApprovalRuleResource;
use App\Filament\Concerns\RunsActions;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditApprovalRule extends EditRecord
{
    use RunsActions;

    protected static string $resource = ApprovalRuleResource::class;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        /** @var ApprovalRule $rule */
        $rule = $this->getRecord();

        return [...$data, 'steps' => $rule->steps->map(fn (ApprovalRuleStep $step): array => [
            'approver_type' => $step->approver_type->value, ...$step->only(['role_id', 'user_id', 'sla_days']),
        ])->all()];
    }

    /** @param ApprovalRule $record */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return $this->runAction(fn (): Model => app(SaveApprovalRule::class)->execute(auth()->user(), $data, $record));
    }

    protected function getRedirectUrl(): string
    {
        return ApprovalRuleResource::getUrl('index');
    }
}
