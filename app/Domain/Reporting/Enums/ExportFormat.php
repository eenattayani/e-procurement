<?php

namespace App\Domain\Reporting\Enums;

use App\Support\Files\FileType;

enum ExportFormat: string
{
    case Excel = 'xlsx';
    case Pdf = 'pdf';

    public function label(): string
    {
        return match ($this) {
            self::Excel => 'Excel',
            self::Pdf => 'PDF',
        };
    }

    public function fileType(): FileType
    {
        return FileType::from($this->value);
    }

    /** Batas baris satu berkas. PDF disusun utuh di memori, sedangkan Excel dibatasi formatnya. */
    public function maxRows(): int
    {
        return $this === self::Pdf ? 1000 : 1_000_000;
    }

    /** Menyusun PDF jauh lebih lambat daripada Excel, jadi lebih cepat dialihkan ke antrean. */
    public function directRows(int $threshold): int
    {
        return $this === self::Pdf ? min($threshold, 100) : $threshold;
    }
}
