<?php

namespace App\Domain\Requisition\Enums;

use App\Support\Enums\Badgeable;

enum RequisitionStatus: string implements Badgeable
{
    case Draft = 'draft';
    case Submitted = 'submitted';
    case Revision = 'revision';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case InSourcing = 'in_sourcing';
    case PartiallyOrdered = 'partially_ordered';
    case Ordered = 'ordered';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Draft => __('Draft'),
            self::Submitted => __('Menunggu persetujuan'),
            self::Revision => __('Perlu revisi'),
            self::Approved => __('Disetujui'),
            self::Rejected => __('Ditolak'),
            self::InSourcing => __('Proses pengadaan'),
            self::PartiallyOrdered => __('Dipesan sebagian'),
            self::Ordered => __('Dipesan'),
            self::Cancelled => __('Dibatalkan'),
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Draft, self::Cancelled => 'gray',
            self::Submitted, self::InSourcing => 'info',
            self::Revision, self::PartiallyOrdered => 'warning',
            self::Approved, self::Ordered => 'success',
            self::Rejected => 'danger',
        };
    }

    public function isEditable(): bool
    {
        return in_array($this, [self::Draft, self::Revision], true);
    }

    /** @return list<self> Status yang membebani anggaran, sehingga dihitung sebagai pemakaian rencana. */
    public static function consuming(): array
    {
        return [self::Approved, self::InSourcing, self::PartiallyOrdered, self::Ordered];
    }

    /** Status saat sebagian jumlahnya dapat tertinggal tanpa dipesan. */
    public function canCloseRemainder(): bool
    {
        return in_array($this, [self::InSourcing, self::PartiallyOrdered], true);
    }

    /** @return list<self> */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Draft => [self::Submitted, self::Cancelled],
            self::Submitted => [self::Revision, self::Rejected, self::Approved],
            self::Revision => [self::Submitted, self::Cancelled],
            self::Approved => [self::InSourcing, self::PartiallyOrdered, self::Ordered, self::Cancelled],
            self::InSourcing => [self::Approved, self::PartiallyOrdered, self::Ordered],
            // Mundur saat PO dibatalkan atau direvisi, mengikuti jumlah yang masih dipesan.
            self::PartiallyOrdered => [self::Ordered, self::InSourcing, self::Approved],
            self::Ordered => [self::PartiallyOrdered, self::InSourcing, self::Approved],
            self::Rejected, self::Cancelled => [],
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return array_column(array_map(fn (self $case): array => [$case->value, $case->label()], self::cases()), 1, 0);
    }
}
