<?php

namespace App\Domain\Ordering;

use App\Domain\Ordering\Models\PurchaseOrderVersion;
use App\Support\Templates\TemplateCode;
use App\Support\Templates\TemplatedNotification;
use Illuminate\Notifications\Messages\MailMessage;

/** Email PO dengan PDF versi yang dikirim sebagai lampiran. */
class OrderSentNotification extends TemplatedNotification
{
    /** @param array<string, string> $data */
    public function __construct(public readonly int $versionId, TemplateCode $code, array $data = [], ?string $actionUrl = null, ?string $actionLabel = null)
    {
        parent::__construct($code, $data, $actionUrl, $actionLabel);
    }

    public function toMail(object $notifiable): MailMessage
    {
        $version = PurchaseOrderVersion::query()->with('purchaseOrder')->findOrFail($this->versionId);
        $pdf = app(PurchaseOrderPdf::class);

        return parent::toMail($notifiable)->attachData($pdf->version($version), $pdf->fileName($version->snapshot['number'], $version->version), ['mime' => 'application/pdf']);
    }
}
