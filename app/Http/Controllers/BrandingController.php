<?php

namespace App\Http\Controllers;

use App\Support\Files\PrivateFile;
use App\Support\Settings\Settings;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Logo dan favicon tampil di halaman masuk, sehingga menjadi satu-satunya berkas yang publik. */
class BrandingController
{
    public function __construct(private readonly Settings $settings) {}

    public function __invoke(string $asset): StreamedResponse
    {
        $file = PrivateFile::query()
            ->where('uuid', $this->settings->string('identity.'.$asset))
            ->where('collection', 'branding')
            ->firstOrFail();

        return Storage::disk($file->disk)->response($file->path, null, [
            'Content-Type' => $file->mime,
            'Cache-Control' => 'public, max-age=86400',
        ]);
    }

    public static function url(string $asset): ?string
    {
        $uuid = app(Settings::class)->string('identity.'.$asset);

        return $uuid === '' ? null : route('branding', ['asset' => $asset, 'v' => substr($uuid, 0, 8)]);
    }
}
