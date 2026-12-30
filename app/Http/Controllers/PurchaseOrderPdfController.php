<?php

namespace App\Http\Controllers;

use App\Domain\Ordering\Enums\OrderStatus;
use App\Domain\Ordering\Models\PurchaseOrder;
use App\Domain\Ordering\PurchaseOrderPdf;
use App\Domain\Vendor\Models\VendorUser;
use App\Http\Controllers\Concerns\ResolvesActor;
use App\Support\Audit\Audit;
use App\Support\Audit\AuditContext;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class PurchaseOrderPdfController
{
    use ResolvesActor;

    /** Semua penolakan menghasilkan 404 agar keberadaan PO tidak bocor. */
    public function __invoke(Request $request, int $order, PurchaseOrderPdf $pdf): Response
    {
        $record = PurchaseOrder::query()->find($order);
        $actor = $record === null ? null : $this->actorAllowed('view', $record);
        abort_if($record === null || $actor === null, 404);

        $requested = $request->integer('version') ?: null;
        $isApproved = ! in_array($record->status, [OrderStatus::Draft, OrderStatus::PendingApproval], true);

        // Vendor hanya mendapat versi yang sudah dikirim. Petugas mendapat pratinjau DRAFT selama versi ini belum disetujui.
        $version = $actor instanceof VendorUser
            ? $record->versions()->whereNotNull('sent_at')->when($requested, fn ($query) => $query->where('version', $requested))->reorder('version', 'desc')->first()
            : $record->versions()->where('version', $requested ?? $record->version)->first();
        abort_if($version === null && ($actor instanceof VendorUser || $requested !== null || $isApproved && $record->status !== OrderStatus::Cancelled), 404);

        app(AuditContext::class)->actingAs($actor, fn () => Audit::record('file.downloaded', $record));

        return response($version === null ? $pdf->draft($record) : $pdf->version($version), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$pdf->fileName((string) $record->number, $version->version ?? $record->version).'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
