<?php

namespace App\Support\Files;

enum FileType: string
{
    case Pdf = 'pdf';
    case Jpg = 'jpg';
    case Png = 'png';
    case Docx = 'docx';
    case Xlsx = 'xlsx';

    public function mime(): string
    {
        return match ($this) {
            self::Pdf => 'application/pdf',
            self::Jpg => 'image/jpeg',
            self::Png => 'image/png',
            self::Docx => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            self::Xlsx => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        };
    }

    /** @return list<string> */
    public function extensions(): array
    {
        return $this === self::Jpg ? ['jpg', 'jpeg'] : [$this->value];
    }
}
