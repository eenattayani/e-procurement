<?php

namespace App\Domain\Performance\Enums;

/** Asal nilai usulan sebuah kriteria. */
enum CriterionSource: string
{
    case Quality = 'quality';
    case Timeliness = 'timeliness';
    case Manual = 'manual';

    public function label(): string
    {
        return match ($this) {
            self::Quality => __('Otomatis: kualitas penerimaan'),
            self::Timeliness => __('Otomatis: ketepatan waktu'),
            self::Manual => __('Diisi penilai'),
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return array_column(array_map(fn (self $case): array => [$case->value, $case->label()], self::cases()), 1, 0);
    }
}
