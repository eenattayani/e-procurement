<?php

namespace App\Domain\Invoicing\Enums;

use App\Support\Enums\Badgeable;

enum InvoiceStatus: string implements Badgeable
{
    case Draft = 'draft';
    case Submitted = 'submitted';
    case Verification = 'verification';
    case Mismatch = 'mismatch';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case PartiallyPaid = 'partially_paid';
    case Paid = 'paid';

    public function label(): string
    {
        return match ($this) {
            self::Draft => __('Draft'),
            self::Submitted => __('Diajukan'),
            self::Verification => __('Diverifikasi'),
            self::Mismatch => __('Tidak cocok'),
            self::Approved => __('Disetujui'),
            self::Rejected => __('Ditolak'),
            self::PartiallyPaid => __('Dibayar sebagian'),
            self::Paid => __('Lunas'),
        };
    }

    /** Hasil pencocokan adalah catatan internal. Vendor diberi tahu lewat alasan pengembalian. */
    public function vendorLabel(): string
    {
        return match ($this) {
            self::Verification, self::Mismatch => __('Sedang diperiksa'),
            default => $this->label(),
        };
    }

    public function vendorColor(): string
    {
        return $this === self::Mismatch ? self::Verification->color() : $this->color();
    }

    public function color(): string
    {
        return match ($this) {
            self::Draft => 'gray',
            self::Submitted => 'info',
            self::Verification => 'primary',
            self::Mismatch, self::PartiallyPaid => 'warning',
            self::Approved, self::Paid => 'success',
            self::Rejected => 'danger',
        };
    }

    /** @return list<self> Sudah diajukan dan belum diputuskan */
    public static function inProcess(): array
    {
        return [self::Submitted, self::Verification, self::Mismatch];
    }

    /** @return list<self> */
    public static function payable(): array
    {
        return [self::Approved, self::PartiallyPaid];
    }

    /** @return list<self> */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Draft => [self::Submitted],
            self::Submitted => [self::Verification, self::Mismatch, self::Draft, self::Rejected],
            self::Verification => [self::Mismatch, self::Approved, self::Draft, self::Rejected],
            self::Mismatch => [self::Verification, self::Approved, self::Draft, self::Rejected],
            self::Approved => [self::PartiallyPaid, self::Paid],
            self::PartiallyPaid => [self::Paid],
            self::Paid, self::Rejected => [],
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return array_column(array_map(fn (self $case): array => [$case->value, $case->label()], self::cases()), 1, 0);
    }
}
