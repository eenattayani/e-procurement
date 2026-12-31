<?php

namespace App\Support\Backup;

use Carbon\CarbonImmutable;

/** Hasil satu proses backup, dibaca dari berkas yang ditulis skripnya. */
final readonly class BackupRun
{
    public function __construct(public string $name, public BackupState $state, public CarbonImmutable $startedAt, public CarbonImmutable $finishedAt, public int $size, public int $keepDays, public string $message) {}

    /** Null bila barisnya tidak lengkap, misalnya server mati saat menulis. */
    public static function fromLine(string $line): ?self
    {
        $data = json_decode($line, true);
        $state = is_array($data) && is_string($data['status'] ?? null) ? BackupState::tryFrom($data['status']) : null;
        $times = is_array($data) ? array_map(fn (string $key): ?CarbonImmutable => self::time($data[$key] ?? null), ['started_at', 'finished_at']) : [null, null];

        if ($state === null || $times[0] === null || $times[1] === null || ! is_string($data['name'] ?? null)) {
            return null;
        }

        return new self($data['name'], $state, $times[0], $times[1], (int) ($data['size'] ?? 0), (int) ($data['keep_days'] ?? 0), is_string($data['message'] ?? null) ? $data['message'] : '');
    }

    private static function time(mixed $value): ?CarbonImmutable
    {
        return is_string($value) && CarbonImmutable::canBeCreatedFromFormat($value, 'Y-m-d\TH:i:s\Z') ? CarbonImmutable::createFromFormat('!Y-m-d\TH:i:s\Z', $value, 'UTC') : null;
    }
}
