<?php

namespace App\Domain\Ordering\Enums;

use App\Support\Enums\Badgeable;

enum OrderStatus: string implements Badgeable
{
    case Draft = 'draft';
    case PendingApproval = 'pending_approval';
    case Approved = 'approved';
    case Sent = 'sent';
    case Acknowledged = 'acknowledged';
    case PartiallyReceived = 'partially_received';
    case Received = 'received';
    case Closed = 'closed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Draft => __('Draft'),
            self::PendingApproval => __('Menunggu persetujuan'),
            self::Approved => __('Disetujui'),
            self::Sent => __('Dikirim ke vendor'),
            self::Acknowledged => __('Dikonfirmasi vendor'),
            self::PartiallyReceived => __('Diterima sebagian'),
            self::Received => __('Diterima'),
            self::Closed => __('Ditutup'),
            self::Cancelled => __('Dibatalkan'),
        };
    }

    /** Draft setelah pernah dikirim berarti sedang direvisi. Tahap internalnya tidak ditampilkan ke vendor. */
    public function vendorLabel(): string
    {
        return match ($this) {
            self::Draft, self::PendingApproval, self::Approved => __('Sedang direvisi'),
            self::Sent => __('Menunggu konfirmasi Anda'),
            self::Acknowledged => __('Sudah Anda konfirmasi'),
            default => $this->label(),
        };
    }

    public function vendorColor(): string
    {
        return match ($this) {
            self::Draft, self::PendingApproval, self::Approved, self::Sent => 'warning',
            default => $this->color(),
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Draft, self::Closed => 'gray',
            self::PendingApproval, self::PartiallyReceived => 'warning',
            self::Approved, self::Received => 'success',
            self::Sent => 'info',
            self::Acknowledged => 'primary',
            self::Cancelled => 'danger',
        };
    }

    /** @return list<self> PO yang sudah disetujui dan membebani anggaran */
    public static function committing(): array
    {
        return [self::Approved, self::Sent, self::Acknowledged, self::PartiallyReceived, self::Received, self::Closed];
    }

    /** @return list<self> */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Draft => [self::PendingApproval, self::Cancelled],
            self::PendingApproval => [self::Draft, self::Approved],
            self::Approved => [self::Sent, self::Draft, self::Cancelled],
            self::Sent => [self::Acknowledged, self::Draft, self::Cancelled],
            self::Acknowledged => [self::PartiallyReceived, self::Received, self::Closed, self::Draft, self::Cancelled],
            self::PartiallyReceived => [self::Received, self::Acknowledged, self::Closed],
            self::Received => [self::PartiallyReceived, self::Acknowledged, self::Closed],
            self::Closed, self::Cancelled => [],
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return array_column(array_map(fn (self $case): array => [$case->value, $case->label()], self::cases()), 1, 0);
    }
}
