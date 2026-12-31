<?php

namespace App\Domain\Performance\Enums;

use App\Support\Enums\Badgeable;
use App\Support\Money\Quantity;
use App\Support\Settings\Settings;

enum Grade: string implements Badgeable
{
    case A = 'A';
    case B = 'B';
    case C = 'C';
    case D = 'D';

    /** Batas bawahnya diatur per klien. */
    public static function fromScore(string $score): self
    {
        $settings = app(Settings::class);

        foreach ([self::A, self::B, self::C] as $grade) {
            if (Quantity::compare($score, (string) $settings->integer('performance.grade_'.strtolower($grade->value))) >= 0) {
                return $grade;
            }
        }

        return self::D;
    }

    public function label(): string
    {
        return match ($this) {
            self::A => __('A - Sangat baik'),
            self::B => __('B - Baik'),
            self::C => __('C - Perlu perbaikan'),
            self::D => __('D - Buruk'),
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::A => 'success',
            self::B => 'info',
            self::C => 'warning',
            self::D => 'danger',
        };
    }

    /** Saran sistem. Keputusan AVL atau blacklist tetap diambil petugas lewat alurnya sendiri. */
    public function recommendation(): string
    {
        return match ($this) {
            self::A => __('Prioritaskan untuk undangan berikutnya dan pertimbangkan masuk AVL.'),
            self::B => __('Pertahankan sebagai vendor aktif.'),
            self::C => __('Minta rencana perbaikan dan pantau di periode berikutnya.'),
            self::D => __('Tinjau kelanjutan kerja sama sebelum mengundang vendor ini lagi.'),
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return array_column(array_map(fn (self $case): array => [$case->value, $case->label()], self::cases()), 1, 0);
    }
}
