<?php

namespace App\Http\Controllers;

use App\Domain\Sourcing\Models\Bid;
use App\Domain\Sourcing\SealedBidReader;
use App\Http\Controllers\Concerns\ResolvesActor;
use App\Support\Audit\Audit;
use App\Support\Audit\AuditContext;
use App\Support\Files\PrivateFile;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class FileDownloadController
{
    use ResolvesActor;

    /** Semua penolakan menghasilkan 404 agar keberadaan berkas tidak bocor. */
    public function __invoke(string $uuid): StreamedResponse
    {
        $file = PrivateFile::query()->with('owner')->where('uuid', $uuid)->first();
        $actor = $file ? $this->actorAllowed('download', $file) : null;

        abort_if($file === null || $actor === null, 404);
        abort_unless(Storage::disk($file->disk)->exists($file->path), 404);

        if ($file->is_sealed) {
            return $this->sealed($file, $actor);
        }

        app(AuditContext::class)->actingAs($actor, fn () => Audit::record('file.downloaded', $file));

        return Storage::disk($file->disk)->download($file->path, $file->original_name, [
            'Content-Type' => $file->mime,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /** Unduhan sebelum pembukaan tidak dicatat, karena catatannya membocorkan siapa yang sudah menawar (K-14). */
    private function sealed(PrivateFile $file, Authenticatable $actor): StreamedResponse
    {
        $content = app(SealedBidReader::class)->file($actor, $file);

        if ($file->owner instanceof Bid && $file->owner->envelope()->whereNotNull('opened_at')->exists()) {
            app(AuditContext::class)->actingAs($actor, fn () => Audit::record('file.downloaded', $file));
        }

        return response()->streamDownload(function () use ($content): void {
            echo $content['contents'];
        }, $content['name'], ['Content-Type' => $content['mime'], 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store']);
    }
}
