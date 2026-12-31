<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Invoicing\Actions\RecordInvoicePayment;
use App\Domain\Invoicing\Models\Invoice;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PaymentController
{
    use ResolvesCodes;

    public function __construct(private readonly InvoiceController $reader) {}

    /** Bukti bayar wajib seperti di layar, sehingga permintaan ini memakai multipart/form-data. */
    public function store(Request $request, int $id, RecordInvoicePayment $record): JsonResponse
    {
        // Invoice yang belum diajukan vendor tidak terlihat oleh akun internal.
        $invoice = Invoice::query()->whereNotNull('submitted_at')->findOrFail($id);
        $this->ensureExact($request->only('amount'), ['amount' => __('Nominal')]);
        $record->execute($request->user(), $invoice, [...$request->only(['amount', 'paid_at', 'reference']), 'file' => $request->file('file')]);

        return new JsonResponse(['data' => $this->reader->detail($invoice->refresh())], 201);
    }
}
