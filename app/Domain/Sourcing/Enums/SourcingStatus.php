<?php

namespace App\Domain\Sourcing\Enums;

use App\Support\Enums\Badgeable;

enum SourcingStatus: string implements Badgeable
{
    case Draft = 'draft';
    case Published = 'published';
    case Closed = 'closed';
    case SubmissionClosed = 'submission_closed';
    case Opened = 'opened';
    case Evaluation = 'evaluation';
    case AwardApproval = 'award_approval';
    case Awarded = 'awarded';
    case Objection = 'objection';
    case Completed = 'completed';
    case Failed = 'failed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Draft => __('Draft'),
            self::Published => __('Menerima penawaran'),
            self::Closed, self::SubmissionClosed => __('Ditutup, belum dibuka'),
            self::Opened => __('Penawaran dibuka'),
            self::Evaluation => __('Evaluasi'),
            self::AwardApproval => __('Persetujuan pemenang'),
            self::Awarded => __('Pemenang ditetapkan'),
            self::Objection => __('Masa sanggah'),
            self::Completed => __('Selesai'),
            self::Failed => __('Gagal'),
            self::Cancelled => __('Dibatalkan'),
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Draft, self::Cancelled => 'gray',
            self::Published => 'info',
            self::Closed, self::SubmissionClosed, self::AwardApproval, self::Objection => 'warning',
            self::Opened, self::Evaluation => 'primary',
            self::Awarded, self::Completed => 'success',
            self::Failed => 'danger',
        };
    }

    /** @return list<self> */
    public function allowedTransitions(SourcingType $type = SourcingType::Rfq): array
    {
        return $type === SourcingType::Tender ? $this->tenderTransitions() : match ($this) {
            self::Draft => [self::Published, self::Cancelled],
            self::Published => [self::Closed, self::Cancelled],
            self::Closed => [self::Evaluation, self::Failed, self::Cancelled],
            self::Evaluation => [self::AwardApproval, self::Failed, self::Cancelled],
            self::AwardApproval => [self::Evaluation, self::Awarded],
            default => [],
        };
    }

    /** Hasilnya sudah final. Tender yang baru menetapkan pemenang masih menunggu masa sanggah. */
    public function isSettled(SourcingType $type): bool
    {
        return in_array($this, [self::Completed, self::Failed, self::Cancelled], true) || ($this === self::Awarded && $type === SourcingType::Rfq);
    }

    /** Status sejak dipublikasikan sampai hasil evaluasi, saat panitia bekerja. */
    public function isCommitteePhase(): bool
    {
        return in_array($this, [self::Published, self::Closed, self::SubmissionClosed, self::Opened, self::Evaluation], true);
    }

    /** @return list<self> */
    private function tenderTransitions(): array
    {
        return match ($this) {
            self::Draft => [self::Published, self::Cancelled],
            self::Published => [self::SubmissionClosed, self::Cancelled],
            self::SubmissionClosed => [self::Opened, self::Failed, self::Cancelled],
            self::Opened => [self::Evaluation, self::Cancelled],
            self::Evaluation => [self::AwardApproval, self::Failed, self::Cancelled],
            self::AwardApproval => [self::Evaluation, self::Awarded],
            self::Awarded => [self::Objection, self::Completed],
            self::Objection => [self::Completed, self::Evaluation],
            default => [],
        };
    }

    /** @return array<string, string> */
    public static function options(SourcingType $type = SourcingType::Rfq): array
    {
        $cases = array_filter(self::cases(), fn (self $case): bool => $case === self::Draft
            || array_filter(self::cases(), fn (self $from): bool => in_array($case, $from->allowedTransitions($type), true)) !== []);

        return array_column(array_map(fn (self $case): array => [$case->value, $case->label()], $cases), 1, 0);
    }
}
