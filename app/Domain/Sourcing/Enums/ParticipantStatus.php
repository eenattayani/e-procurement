<?php

namespace App\Domain\Sourcing\Enums;

use App\Support\Enums\Badgeable;

/** Peserta RFQ tidak perlu mendaftar. Peserta tender baru dapat menawar setelah mendaftar. */
enum ParticipantStatus: string implements Badgeable
{
    case Invited = 'invited';
    case Registered = 'registered';

    public function label(): string
    {
        return match ($this) {
            self::Invited => __('Diundang'),
            self::Registered => __('Terdaftar'),
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Invited => 'gray',
            self::Registered => 'success',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return array_column(array_map(fn (self $case): array => [$case->value, $case->label()], self::cases()), 1, 0);
    }
}
