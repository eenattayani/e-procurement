<?php

namespace App\Domain\Ordering;

use App\Domain\Ordering\Models\PurchaseOrder;
use App\Domain\Ordering\Models\PurchaseOrderVersion;
use App\Support\Pdf\Letterhead;
use App\Support\Settings\Settings;
use App\Support\Templates\TemplateCode;
use App\Support\Templates\TemplateRenderer;
use BaconQrCode\Renderer\GDLibRenderer;
use BaconQrCode\Writer;
use Illuminate\Support\Str;

/** PDF berkop dengan QR verifikasi. Versi yang disetujui selalu dibuat dari salinannya, sehingga isinya tidak berubah. */
class PurchaseOrderPdf
{
    public function __construct(private readonly OrderSnapshot $snapshot, private readonly TemplateRenderer $templates, private readonly Settings $settings, private readonly Letterhead $letterhead) {}

    public function version(PurchaseOrderVersion $version): string
    {
        $order = $version->purchaseOrder;

        return $this->render($version->snapshot, $this->verificationUrl((string) $order?->verification_token, $version->version), $version->approved_at?->timezone($this->settings->timezone())->format('d/m/Y'));
    }

    /** Pratinjau sebelum disetujui, tanpa QR dan dengan tanda DRAFT. */
    public function draft(PurchaseOrder $order): string
    {
        return $this->render($this->snapshot->build($order), null, null);
    }

    public function fileName(string $number, int $version): string
    {
        return Str::of($number)->replaceMatches('/[^A-Za-z0-9]+/', '-')->trim('-')."-v{$version}.pdf";
    }

    public function verificationUrl(string $token, int $version): string
    {
        return route('orders.verify', ['token' => $token, 'v' => $version]);
    }

    /** @param array<string, mixed> $snapshot */
    private function render(array $snapshot, ?string $url, ?string $approvedOn): string
    {
        $text = $this->templates->render(TemplateCode::OrderDocument, ['nomor' => $snapshot['number'], 'vendor' => (string) $snapshot['vendor']['name'], 'versi' => (string) $snapshot['version']]);

        return $this->letterhead->render('pdf.purchase-order', [
            'order' => $snapshot, 'title' => $text['subject'], 'closing' => $text['body'], 'url' => $url, 'approvedOn' => $approvedOn,
            'qr' => $url === null ? null : 'data:image/png;base64,'.base64_encode((new Writer(new GDLibRenderer(220, 1)))->writeString($url)),
        ]);
    }
}
