<?php

namespace App\Domain\Master\Actions;

use App\Domain\Administration\Models\User;
use App\Domain\Master\Models\Holiday;
use App\Support\Actions\Action;

class DeleteHoliday extends Action
{
    public function execute(User $actor, Holiday $holiday): void
    {
        $this->authorize($actor, 'delete', $holiday);

        $this->transact($actor, fn () => $holiday->delete());
    }
}
