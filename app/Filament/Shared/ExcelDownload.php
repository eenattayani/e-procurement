<?php

namespace App\Filament\Shared;

use App\Support\Files\FileType;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class ExcelDownload
{
    /** Berkas sementara dihapus setelah terkirim. */
    public static function make(string $path, string $name): StreamedResponse
    {
        return response()->streamDownload(function () use ($path): void {
            readfile($path);
            @unlink($path);
        }, $name, ['Content-Type' => FileType::Xlsx->mime()]);
    }
}
