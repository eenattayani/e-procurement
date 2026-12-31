<?php

namespace App\Support\Backup;

use App\Support\Settings\Settings;

class BackupHistory
{
    public function __construct(private readonly Settings $settings) {}

    /** @return list<BackupRun> Terbaru lebih dulu */
    public function runs(): array
    {
        $path = config('backup.status_path').'/history.jsonl';
        $lines = is_file($path) && is_readable($path) ? file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) : [];

        return array_reverse(array_values(array_filter(array_map(BackupRun::fromLine(...), $lines === false ? [] : $lines))));
    }

    public function lastSuccess(): ?BackupRun
    {
        foreach ($this->runs() as $run) {
            if ($run->state === BackupState::Success) {
                return $run;
            }
        }

        return null;
    }

    /** Null bila cadangan terbaru sah, ada di luar server, dan belum terlalu lama. */
    public function problem(): ?string
    {
        $latest = $this->runs()[0] ?? null;

        if ($latest === null) {
            return __('Belum ada backup yang tercatat. Pasang jadwal backup menurut docs/BACKUP-RESTORE.md.');
        }

        if ($latest->state !== BackupState::Success) {
            return __('Backup terakhir bermasalah: :message.', ['message' => rtrim($latest->message, '.')]);
        }

        if ($latest->finishedAt->diffInHours(now()) > config('backup.max_age_hours')) {
            return __('Backup terakhir yang berhasil sudah lama, yaitu :time. Periksa apakah jadwalnya masih berjalan.', ['time' => $latest->finishedAt->timezone($this->settings->timezone())->format('d/m/Y H:i')]);
        }

        return null;
    }
}
