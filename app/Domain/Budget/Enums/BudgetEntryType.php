<?php

namespace App\Domain\Budget\Enums;

use App\Support\Enums\Badgeable;

/** Peristiwa yang mengubah saldo anggaran (ARCHITECTURE bagian 7). */
enum BudgetEntryType: string implements Badgeable
{
    case Allocation = 'allocation';
    case Reserve = 'reserve';
    case ReserveRelease = 'reserve_release';
    case Commit = 'commit';
    case CommitRelease = 'commit_release';
    case Realize = 'realize';

    public function label(): string
    {
        return match ($this) {
            self::Allocation => __('Alokasi'),
            self::Reserve => __('Pencadangan PR'),
            self::ReserveRelease => __('Pelepasan cadangan PR'),
            self::Commit => __('Komitmen PO'),
            self::CommitRelease => __('Pelepasan komitmen PO'),
            self::Realize => __('Realisasi invoice'),
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Allocation => 'success',
            self::Reserve => 'warning',
            self::Commit => 'info',
            self::Realize => 'primary',
            self::ReserveRelease, self::CommitRelease => 'gray',
        };
    }
}
