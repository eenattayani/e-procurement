<?php

namespace App\Support\Pdf;

use App\Support\Files\PrivateFile;
use App\Support\Settings\Settings;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Storage;

/** Merender dokumen PDF dengan kop perusahaan. Skrip, PHP, dan sumber daya luar selalu dimatikan. */
class Letterhead
{
    public function __construct(private readonly Settings $settings) {}

    /** @param array<string, mixed> $data */
    public function render(string $view, array $data, bool $landscape = false): string
    {
        return Pdf::setOption(['isRemoteEnabled' => false, 'isPhpEnabled' => false, 'isJavascriptEnabled' => false, 'defaultFont' => 'DejaVu Sans'])
            ->loadView($view, [
                ...$data, 'logo' => $this->logo(),
                'company' => ['name' => $this->settings->string('identity.company_name'), 'address' => $this->settings->string('identity.address'), 'letterhead' => $this->settings->string('identity.letterhead')],
                'color' => $this->settings->string('identity.primary_color'), 'timezone' => $this->settings->timezone(),
            ])->setPaper('a4', $landscape ? 'landscape' : 'portrait')->output();
    }

    private function logo(): ?string
    {
        $file = PrivateFile::query()->where(['uuid' => $this->settings->string('identity.logo'), 'collection' => 'branding'])->first();
        $contents = $file === null ? null : Storage::disk($file->disk)->get($file->path);

        return $file === null || $contents === null ? null : "data:{$file->mime};base64,".base64_encode($contents);
    }
}
