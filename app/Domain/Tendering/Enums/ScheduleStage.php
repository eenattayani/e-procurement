<?php

namespace App\Domain\Tendering\Enums;

/** Tahap selain batas penawaran. Batas penawaran hanya disimpan di paket agar tidak ada dua nilai. */
enum ScheduleStage: string
{
    case Registration = 'registration';
    case Aanwijzing = 'aanwijzing';
    case Opening = 'opening';
    case Announcement = 'announcement';

    public function label(): string
    {
        return match ($this) {
            self::Registration => __('Batas pendaftaran'),
            self::Aanwijzing => __('Aanwijzing'),
            self::Opening => __('Pembukaan penawaran'),
            self::Announcement => __('Rencana pengumuman pemenang'),
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return array_column(array_map(fn (self $case): array => [$case->value, $case->label()], self::cases()), 1, 0);
    }
}
