<?php

namespace App\Domain\Sourcing\Enums;

use App\Domain\Requisition\Enums\ProcurementMethod;
use App\Support\Numbering\DocumentType;

/** RFQ dan tender memakai tabel yang sama (K-07). */
enum SourcingType: string
{
    case Rfq = 'rfq';
    case Tender = 'tender';

    public function label(): string
    {
        return match ($this) {
            self::Rfq => __('RFQ'),
            self::Tender => __('Tender'),
        };
    }

    public function documentType(): DocumentType
    {
        return match ($this) {
            self::Rfq => DocumentType::Rfq,
            self::Tender => DocumentType::Tender,
        };
    }

    public function method(): ProcurementMethod
    {
        return match ($this) {
            self::Rfq => ProcurementMethod::Rfq,
            self::Tender => ProcurementMethod::Tender,
        };
    }

    /** Status setelah batas waktu lewat dan sebelum penawaran dibuka. */
    public function closedStatus(): SourcingStatus
    {
        return match ($this) {
            self::Rfq => SourcingStatus::Closed,
            self::Tender => SourcingStatus::SubmissionClosed,
        };
    }

    /** Status akhir yang mengizinkan PO atau kontrak dibuat. */
    public function orderableStatus(): SourcingStatus
    {
        return match ($this) {
            self::Rfq => SourcingStatus::Awarded,
            self::Tender => SourcingStatus::Completed,
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return array_column(array_map(fn (self $case): array => [$case->value, $case->label()], self::cases()), 1, 0);
    }
}
