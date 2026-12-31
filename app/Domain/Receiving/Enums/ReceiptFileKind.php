<?php

namespace App\Domain\Receiving\Enums;

use App\Support\Files\FileType;

/** Nilainya menjadi nama koleksi berkas. */
enum ReceiptFileKind: string
{
    case DeliveryNote = 'receipt_delivery_note';
    case Photo = 'receipt_photo';
    case Minutes = 'receipt_minutes';

    public function label(): string
    {
        return match ($this) {
            self::DeliveryNote => __('Surat jalan'),
            self::Photo => __('Foto'),
            self::Minutes => __('BAST'),
        };
    }

    /** @return list<FileType>|null */
    public function allowedTypes(): ?array
    {
        return $this === self::Photo ? [FileType::Jpg, FileType::Png] : null;
    }

    /** @return array<string, string> Yang dapat diunggah. BAST hanya dibuat sistem. */
    public static function uploadable(): array
    {
        return [self::DeliveryNote->value => self::DeliveryNote->label(), self::Photo->value => self::Photo->label()];
    }
}
