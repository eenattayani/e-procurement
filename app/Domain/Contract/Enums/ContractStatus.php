<?php

namespace App\Domain\Contract\Enums;

use App\Support\Enums\Badgeable;

enum ContractStatus: string implements Badgeable
{
    case Draft = 'draft';
    case PendingApproval = 'pending_approval';
    case Active = 'active';
    case Expired = 'expired';
    case Completed = 'completed';
    case Terminated = 'terminated';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Draft => __('Draft'),
            self::PendingApproval => __('Menunggu persetujuan'),
            self::Active => __('Aktif'),
            self::Expired => __('Berakhir'),
            self::Completed => __('Selesai'),
            self::Terminated => __('Dihentikan'),
            self::Cancelled => __('Dibatalkan'),
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Draft, self::Completed => 'gray',
            self::PendingApproval, self::Expired => 'warning',
            self::Active => 'success',
            self::Terminated, self::Cancelled => 'danger',
        };
    }

    /** @return list<self> */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Draft => [self::PendingApproval, self::Cancelled],
            self::PendingApproval => [self::Draft, self::Active],
            self::Active => [self::Expired, self::Completed, self::Terminated],
            self::Expired => [self::Active, self::Completed, self::Terminated],
            self::Completed, self::Terminated, self::Cancelled => [],
        };
    }

    public function isRunning(): bool
    {
        return $this === self::Active || $this === self::Expired;
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return array_column(array_map(fn (self $case): array => [$case->value, $case->label()], self::cases()), 1, 0);
    }
}
