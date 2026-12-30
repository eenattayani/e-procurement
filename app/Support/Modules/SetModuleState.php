<?php

namespace App\Support\Modules;

use App\Domain\Administration\Models\User;
use App\Support\Actions\Action;
use Illuminate\Support\Facades\DB;

class SetModuleState extends Action
{
    public function __construct(private readonly Modules $modules) {}

    public function execute(User $actor, Module $module, bool $enabled): ModuleState
    {
        $this->authorize($actor, 'update', ModuleState::class);

        return $this->transact($actor, function () use ($actor, $module, $enabled): ModuleState {
            $state = ModuleState::query()->updateOrCreate(
                ['module' => $module],
                ['is_enabled' => $enabled, 'changed_by' => $actor->id],
            );

            DB::afterCommit(fn () => $this->modules->flush());

            return $state;
        });
    }
}
