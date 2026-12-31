<?php

namespace App\Console\Commands;

use App\Domain\Administration\Enums\Permission;
use App\Domain\Administration\Models\User;
use App\Filament\Admin\Pages\BackupStatus;
use App\Support\Backup\BackupHistory;
use App\Support\Templates\TemplateCode;
use App\Support\Templates\TemplatedNotification;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Notification;

class CheckBackupCommand extends Command
{
    protected $signature = 'backup:check';

    protected $description = 'Memberi tahu administrator bila backup gagal, terlambat, atau hanya ada di server ini';

    public function handle(BackupHistory $history): int
    {
        $problem = $history->problem();

        if ($problem === null) {
            $this->info(__('Backup terakhir berhasil dan masih baru.'));

            return self::SUCCESS;
        }

        $this->error($problem);
        Notification::send(User::query()->permission(Permission::ConfigurationManage->value)->where('is_active', true)->get(),
            new TemplatedNotification(TemplateCode::BackupProblem, ['masalah' => $problem], BackupStatus::getUrl(panel: 'admin'), __('Buka status backup')));

        return self::FAILURE;
    }
}
