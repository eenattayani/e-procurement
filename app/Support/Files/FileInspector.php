<?php

namespace App\Support\Files;

use finfo;
use ZipArchive;

/** Menentukan jenis berkas dari isinya, bukan dari nama atau klaim browser. */
class FileInspector
{
    private const array ZIP_MIMES = ['application/zip', 'application/octet-stream', 'application/x-zip-compressed'];

    public function detect(string $path): ?FileType
    {
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($path) ?: '';

        return match (true) {
            $mime === FileType::Pdf->mime() => FileType::Pdf,
            $mime === FileType::Jpg->mime() => FileType::Jpg,
            $mime === FileType::Png->mime() => FileType::Png,
            $mime === FileType::Docx->mime(), $mime === FileType::Xlsx->mime(), in_array($mime, self::ZIP_MIMES, true) => $this->detectOffice($path),
            default => null,
        };
    }

    private function detectOffice(string $path): ?FileType
    {
        $zip = new ZipArchive;

        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            return null;
        }

        try {
            $hasMacro = $zip->locateName('vbaProject.bin', ZipArchive::FL_NODIR) !== false;

            return match (true) {
                $hasMacro, $zip->locateName('[Content_Types].xml') === false => null,
                $zip->locateName('word/document.xml') !== false => FileType::Docx,
                $zip->locateName('xl/workbook.xml') !== false => FileType::Xlsx,
                default => null,
            };
        } finally {
            $zip->close();
        }
    }
}
