<?php

namespace App\Domain\Invoicing\Actions;

use App\Domain\Contract\Models\ContractTerm;
use App\Domain\Invoicing\Enums\InvoiceFileKind;
use App\Domain\Invoicing\Enums\InvoiceStatus;
use App\Domain\Invoicing\InvoiceSources;
use App\Domain\Invoicing\InvoiceTotals;
use App\Domain\Invoicing\Models\Invoice;
use App\Domain\Invoicing\Models\InvoiceItem;
use App\Domain\Ordering\Enums\OrderStatus;
use App\Domain\Ordering\Models\PurchaseOrder;
use App\Domain\Ordering\Models\PurchaseOrderItem;
use App\Domain\Vendor\Models\VendorUser;
use App\Support\Audit\Audit;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Files\StorePrivateFile;
use App\Support\Money\Money;
use App\Support\Money\Quantity;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Draft invoice dari vendor. Vendor mengisi jumlah dan harga sesuai dokumen invoicenya, dan selisihnya terlihat saat pencocokan.
 * Pajak dan diskon selalu dihitung server. Invoice termin mengambil jumlah dari BAST-nya.
 */
class SaveInvoice extends InvoiceAction
{
    public function __construct(private readonly InvoiceSources $sources, private readonly InvoiceTotals $totals, private readonly StorePrivateFile $files) {}

    /** @param array<string, mixed> $data `lines` merujuk ID item PO */
    public function execute(VendorUser $actor, array $data, PurchaseOrder|Invoice $target): Invoice
    {
        if ($target instanceof PurchaseOrder) {
            $this->authorize($actor, 'create', Invoice::class);
            $this->authorize($actor, 'view', $target);
        } else {
            $this->authorize($actor, 'update', $target);
        }

        $validated = $this->validate($data);

        try {
            return $this->transact($actor, fn (): Invoice => $this->save($actor, $data, $validated, $target));
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['vendor_invoice_number' => __('Nomor invoice atau termin ini sudah dipakai invoice lain.')]);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $validated
     */
    private function save(VendorUser $actor, array $data, array $validated, PurchaseOrder|Invoice $target): Invoice
    {
        if ($target instanceof PurchaseOrder) {
            $order = PurchaseOrder::query()->lockForUpdate()->findOrFail($target->id);
            $invoice = (new Invoice)->forceFill(['purchase_order_id' => $order->id, 'vendor_id' => $order->vendor_id, 'status' => InvoiceStatus::Draft, 'created_by' => $actor->id]);
        } else {
            [$order, $invoice] = $this->lock($target, InvoiceStatus::Draft);

            if (isset($data['lock_version']) && (int) $data['lock_version'] !== $invoice->lock_version) {
                throw new BusinessRuleException(__('Invoice ini sudah diubah di jendela lain. Muat ulang halaman sebelum menyimpan.'));
            }
        }

        if (! in_array($order->status, [OrderStatus::PartiallyReceived, OrderStatus::Received], true)) {
            throw new BusinessRuleException(__('Invoice baru dapat dibuat setelah barang atau jasa diterima.'));
        }

        if (Invoice::query()->where(['vendor_id' => $order->vendor_id, 'vendor_invoice_number' => $validated['vendor_invoice_number']])->when($invoice->id, fn ($query, int $id) => $query->whereKeyNot($id))->exists()) {
            throw ValidationException::withMessages(['vendor_invoice_number' => __('Nomor invoice ini sudah pernah dipakai.')]);
        }

        $isNew = ! $invoice->exists;
        $term = isset($validated['contract_term_id']) ? $this->term($order, (int) $validated['contract_term_id'], $invoice->id) : null;
        $items = $term === null ? $this->items($order, $validated['lines'] ?? [], $invoice->id) : $this->termItems($order, $term);
        $this->totals->apply($invoice, $order, $items);
        $invoice->fill(collect($validated)->only($invoice->getFillable())->all())->forceFill(['contract_term_id' => $term?->id, 'lock_version' => $invoice->lock_version + 1])->save();
        $invoice->items()->delete();
        $invoice->items()->saveMany($items);
        $this->totals->storeTaxes($invoice, $order->taxes()->orderBy('id')->get());

        if ($isNew) {
            Audit::record('invoice.created', $invoice);
        }

        $this->replaceFile($actor, $invoice, $data['file'] ?? null, InvoiceFileKind::Document);
        $this->replaceFile($actor, $invoice, $data['tax_file'] ?? null, InvoiceFileKind::TaxInvoice);

        return $invoice->unsetRelations();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function validate(array $data): array
    {
        return Validator::make($data, [
            'vendor_invoice_number' => ['required', 'string', 'max:100'], 'invoice_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.Invoice::today()],
            'tax_invoice_number' => ['nullable', 'string', 'max:50'], 'note' => ['nullable', 'string', 'max:5000'], 'contract_term_id' => ['nullable', 'integer'],
            'lines' => ['nullable', 'array', 'max:200'], 'lines.*.id' => ['required', 'integer', 'distinct'],
            'lines.*.quantity' => ['required', 'numeric', 'decimal:0,4', 'min:0', 'max:99999999999'], 'lines.*.unit_price' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:99999999999999'],
        ], attributes: [
            'vendor_invoice_number' => __('Nomor invoice'), 'invoice_date' => __('Tanggal invoice'), 'tax_invoice_number' => __('Nomor faktur pajak'), 'note' => __('Catatan'), 'contract_term_id' => __('Termin'),
            'lines.*.quantity' => __('Jumlah'), 'lines.*.unit_price' => __('Harga satuan'),
        ])->validate();
    }

    private function term(PurchaseOrder $order, int $id, ?int $invoiceId): ContractTerm
    {
        return $this->sources->terms($order, $invoiceId)->firstWhere('id', $id)
            ?? throw ValidationException::withMessages(['contract_term_id' => __('Termin ini belum memiliki BAST atau sudah ditagih.')]);
    }

    /** @return Collection<int, InvoiceItem> */
    private function termItems(PurchaseOrder $order, ContractTerm $term): Collection
    {
        $prices = $order->items()->pluck('unit_price', 'id');

        return collect($this->sources->termQuantities($order, $term))
            ->map(fn (string $quantity, int $id): InvoiceItem => (new InvoiceItem)->forceFill(['po_item_id' => $id, 'quantity' => $quantity, 'unit_price' => $prices[$id]]))->values();
    }

    /**
     * @param  array<int, array{id: int|string, quantity: string, unit_price: string}>  $lines
     * @return Collection<int, InvoiceItem>
     */
    private function items(PurchaseOrder $order, array $lines, ?int $invoiceId): Collection
    {
        if (! $this->sources->allowsQuantities($order)) {
            throw ValidationException::withMessages(['contract_term_id' => __('PO ini ditagih per termin. Pilih terminnya.')]);
        }

        $orderItems = $order->items()->with('unit')->get()->keyBy('id');
        $billable = $this->sources->billable($order, $invoiceId);
        $items = [];
        $errors = [];

        foreach ($lines as $index => $line) {
            /** @var PurchaseOrderItem $orderItem */
            $orderItem = $orderItems->get((int) $line['id']) ?? throw new BusinessRuleException(__('Ada item yang bukan bagian dari PO ini.'));
            $quantity = (string) $line['quantity'];

            if (Quantity::compare($quantity, '0') === 0) {
                continue;
            }

            $places = $orderItem->unit->decimal_places ?? 4;

            if (strlen(rtrim(explode('.', $quantity)[1] ?? '', '0')) > $places && Quantity::compare($quantity, $billable[$orderItem->id]) !== 0) {
                $errors["lines.{$index}.quantity"] = __('Jumlah ":item" menerima paling banyak :places angka desimal.', ['item' => $orderItem->description, 'places' => $places]);
            } elseif (Quantity::compare($quantity, $orderItem->quantity) > 0) {
                $errors["lines.{$index}.quantity"] = __('Jumlah ":item" melebihi jumlah pada PO, yaitu :quantity.', ['item' => $orderItem->description, 'quantity' => Quantity::format($orderItem->quantity)]);
            } elseif (Money::of((string) $line['unit_price'])->multiply($quantity)->compare(Money::of($orderItem->discount)->portion($quantity, $orderItem->quantity)) < 0) {
                $errors["lines.{$index}.unit_price"] = __('Harga ":item" lebih kecil dari diskon PO.', ['item' => $orderItem->description]);
            }

            $items[] = (new InvoiceItem)->forceFill(['po_item_id' => $orderItem->id, 'quantity' => Quantity::add($quantity, '0'), 'unit_price' => Money::of((string) $line['unit_price'])->amount]);
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $items === [] ? throw ValidationException::withMessages(['lines' => __('Isi jumlah untuk minimal satu item.')]) : collect($items);
    }

    private function replaceFile(VendorUser $actor, Invoice $invoice, mixed $file, InvoiceFileKind $kind): void
    {
        if (! $file instanceof UploadedFile) {
            return;
        }

        foreach ($invoice->files()->where('collection', $kind->value)->get() as $old) {
            $old->delete();
            DB::afterCommit(fn () => Storage::disk($old->disk)->delete($old->path));
        }

        try {
            $this->files->execute($actor, $file, $kind->value, $invoice);
        } catch (ValidationException $exception) {
            throw ValidationException::withMessages([$kind === InvoiceFileKind::Document ? 'file' : 'tax_file' => $exception->errors()['file'] ?? $exception->getMessage()]);
        }
    }
}
