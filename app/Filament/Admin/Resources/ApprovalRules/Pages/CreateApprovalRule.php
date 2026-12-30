<?php

namespace App\Filament\Admin\Resources\ApprovalRules\Pages;

use App\Domain\Approval\Actions\SaveApprovalRule;
use App\Filament\Admin\Resources\ApprovalRules\ApprovalRuleResource;
use App\Filament\Concerns\RunsActions;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateApprovalRule extends CreateRecord
{
    use RunsActions;

    protected static string $resource = ApprovalRuleResource::class;

    protected static bool $canCreateAnother = false;

    protected function handleRecordCreation(array $data): Model
    {
        return $this->runAction(fn (): Model => app(SaveApprovalRule::class)->execute(auth()->user(), $data));
    }

    protected function getRedirectUrl(): string
    {
        return ApprovalRuleResource::getUrl('index');
    }
}
