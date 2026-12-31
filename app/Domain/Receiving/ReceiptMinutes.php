<?php

namespace App\Domain\Receiving;

use App\Domain\Receiving\Enums\ReceiptFileKind;
use App\Domain\Receiving\Enums\ReceiptType;
use App\Domain\Receiving\Models\Receipt;
use App\Domain\Receiving\Models\ReceiptItem;
use App\Support\Files\PrivateFile;
use App\Support\Files\StorePrivateFile;
use App\Support\Money\Quantity;
use App\Support\Pdf\Letterhead;
use App\Support\Templates\TemplateCode;
use App\Support\Templates\TemplateRenderer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/** Membuat PDF BAST saat penerimaan disahkan. Berkasnya disimpan sekali dan tidak dibuat ulang. */
class ReceiptMinutes
{
    public function __construct(private readonly Letterhead $letterhead, private readonly TemplateRenderer $templates, private readonly StorePrivateFile $files) {}

    public function create(Model $actor, Receipt $receipt): PrivateFile
    {
        $order = $receipt->purchaseOrder()->with(['vendor', 'contract'])->firstOrFail();
        $term = $receipt->term()->first();
        $text = $this->templates->render(TemplateCode::ReceiptMinutes, ['nomor' => (string) $receipt->number, 'po' => (string) $order->number, 'vendor' => (string) $order->vendor?->name]);
        $rows = $receipt->items()->with('orderItem.unit')->get()->toBase()->map(fn (ReceiptItem $item): array => [
            (string) $item->orderItem?->description, (string) $item->orderItem?->unit?->name, Quantity::format($item->orderItem->quantity ?? '0'), Quantity::format($item->quantity_received),
            Quantity::format($item->quantity_accepted), Quantity::format($item->quantity_rejected), $item->nonconformity ?? '-',
        ])->all();

        $pdf = $this->letterhead->render('pdf.minutes', [
            'title' => $text['subject'], 'closing' => $text['body'], 'number' => (string) $receipt->number,
            'facts' => array_filter([
                __('Purchase Order') => (string) $order->number, __('Kontrak') => (string) $order->contract?->number,
                __('Termin') => $term === null ? '' : "{$term->name} (".Quantity::format($term->percentage).'%)', __('Vendor') => (string) $order->vendor?->name,
                __('Jenis') => $receipt->type->label(), __('Tanggal terima') => $receipt->received_at->format('d/m/Y'), __('Nomor surat jalan') => (string) $receipt->delivery_note_number,
                __('Dicatat oleh') => (string) $receipt->creator?->name, __('Diperiksa oleh') => (string) $receipt->inspector?->name, __('Catatan') => (string) $receipt->note,
            ]),
            'sections' => [[
                'heading' => $receipt->type === ReceiptType::Goods ? __('Barang yang diterima') : __('Pekerjaan yang diterima'),
                'columns' => [__('Uraian'), __('Satuan'), __('Jumlah PO'), __('Datang'), __('Baik'), __('Ditolak'), __('Ketidaksesuaian')], 'rows' => $rows,
            ]],
            'signatures' => [__('Yang menyerahkan') => (string) $order->vendor?->name, __('Yang menerima') => (string) $receipt->poster?->name],
        ]);

        return $this->files->generated($actor, $pdf, 'bast-'.Str::slug(str_replace('/', '-', (string) $receipt->number)).'.pdf', ReceiptFileKind::Minutes->value, $receipt);
    }
}
