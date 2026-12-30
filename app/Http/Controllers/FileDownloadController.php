<?php

namespace App\Http\Controllers;

use App\Support\Audit\Audit;
use App\Support\Audit\AuditContext;
use App\Support\Files\PrivateFile;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class FileDownloadController
{
    /** Semua penolakan menghasilkan 404 agar keberadaan berkas tidak bocor. */
    public function __invoke(string $uuid): StreamedResponse
    {
        $file = PrivateFile::query()->with('owner')->where('uuid', $uuid)->first();
        $actor = $file ? $this->authorizedActor($file) : null;

        abort_if($file === null || $actor === null, 404);
        abort_unless(Storage::disk($file->disk)->exists($file->path), 404);

        app(AuditContext::class)->actingAs($actor, fn () => Audit::record('file.downloaded', $file));

        return Storage::disk($file->disk)->download($file->path, $file->original_name, [
            'Content-Type' => $file->mime,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    private function authorizedActor(PrivateFile $file): ?Authenticatable
    {
        foreach (['web', 'vendor'] as $guard) {
            $actor = Auth::guard($guard)->user();

            if ($actor === null) {
                continue;
            }

            // Route ini di luar panel, sehingga kewajiban 2FA diperiksa ulang di sini.
            if ($actor->requiresMfa() && ! $actor->hasMfaEnabled()) {
                continue;
            }

            if (Gate::forUser($actor)->allows('download', $file)) {
                return $actor;
            }
        }

        return null;
    }
}
