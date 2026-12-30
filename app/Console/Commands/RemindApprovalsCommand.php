<?php

namespace App\Console\Commands;

use App\Domain\Approval\Actions\SendApprovalReminders;
use Illuminate\Console\Command;

class RemindApprovalsCommand extends Command
{
    protected $signature = 'approvals:remind';

    protected $description = 'Mengingatkan penyetuju tentang persetujuan yang lewat batas waktu';

    public function handle(SendApprovalReminders $action): int
    {
        $this->info(__(':count persetujuan diingatkan.', ['count' => $action->execute()]));

        return self::SUCCESS;
    }
}
