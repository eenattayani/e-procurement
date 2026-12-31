<?php

namespace App\Domain\Receiving\Actions;

use App\Domain\Administration\Models\User;
use App\Domain\Contract\Models\ContractTerm;
use App\Domain\Ordering\Enums\OrderStatus;
use App\Domain\Ordering\Models\PurchaseOrder;
use App\Domain\Ordering\Models\PurchaseOrderItem;
use App\Domain\Receiving\Enums\ReceiptStatus;
use App\Domain\Receiving\Enums\ReceiptType;
use App\Domain\Receiving\Models\Receipt;
use App\Domain\Receiving\Models\ReceiptItem;
use App\Support\Audit\Audit;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Modules\Module;
use App\Support\Modules\Modules;
use App\Support\Money\Quantity;
use App\Support\Numbering\DocumentNumberGenerator;
use App\Support\Numbering\DocumentType;
use App\Support\Settings\Settings;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Mencatat barang yang datang atau progres jasa. Jumlah PO belum berubah sampai penerimaan disahkan.
 * Penerimaan per termin menghitung jumlahnya sendiri dari persentase termin.
 */
class SaveReceipt extends ReceiptAction
{
    public function __construct(private readonly DocumentNumberGenerator $numbers, private readonly Settings $settings, private readonly Modules $modules) {}

    /** @param array<string, mixed> $data `lines` merujuk ID item PO */
    public function execute(User $actor, array $data, PurchaseOrder|Receipt $target): Receipt
    {
        $isNew = $target instanceof PurchaseOrder;
        $this->authorize($actor, $isNew ? 'create' : 'update', $isNew ? Receipt::class : $target);
        $validated = $this->validate($data);

        return $this->transact($actor, function () use ($actor, $data, $validated, $target): Receipt {
            if ($target instanceof PurchaseOrder) {
                $order = $this->lockOrder($actor, $target->id);
                $receipt = (new Receipt)->forceFill(['purchase_order_id' => $order->id, 'status' => ReceiptStatus::Draft, 'created_by' => $actor->id]);
            } else {
                [$order, $receipt] = $this->lock($actor, $target, ReceiptStatus::Draft);

                if (isset($data['lock_version']) && (int) $data['lock_version'] !== $receipt->lock_version) {
                    throw new BusinessRuleException(__('Penerimaan ini sudah diubah di jendela lain. Muat ulang halaman sebelum menyimpan.'));
                }
            }

            if (! in_array($order->status, [OrderStatus::Acknowledged, OrderStatus::PartiallyReceived], true)) {
                throw new BusinessRuleException(__('Penerimaan hanya untuk PO yang sudah dikonfirmasi vendor dan belum diterima penuh. Status PO ini :status.', ['status' => $order->status->label()]));
            }

            $term = isset($validated['contract_term_id']) ? $this->term($order, (int) $validated['contract_term_id']) : null;
            $this->ensureSameBasis($order, $receipt, $term);
            $items = $order->items()->with('unit')->lockForUpdate()->get()->keyBy('id');
            $quantities = $term === null ? $this->quantities($items->all(), $validated['lines'] ?? []) : $this->termQuantities($order, $term, $items->all(), $receipt->id);
            $receipt->fill(collect($validated)->only($receipt->getFillable())->all())
                ->forceFill(['contract_term_id' => $term?->id, 'lock_version' => $receipt->lock_version + 1, ...($term === null ? [] : ['type' => ReceiptType::Service])])->save();
            $receipt->items()->delete();

            foreach ($quantities as $id => $quantity) {
                $receipt->items()->save((new ReceiptItem)->forceFill(['po_item_id' => $id, 'quantity_received' => $quantity, 'quantity_accepted' => $quantity]));
            }

            if ($receipt->number === null) {
                $receipt->forceFill(['number' => $this->numbers->next(DocumentType::Receipt)])->save();
                Audit::record('receipt.created', $receipt);
            }

            return $receipt->unsetRelations();
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function validate(array $data): array
    {
        $data['type'] = ($data['type'] ?? null) instanceof ReceiptType ? $data['type']->value : ($data['type'] ?? null);

        return Validator::make($data, [
            'type' => ['required', Rule::enum(ReceiptType::class)], 'contract_term_id' => ['nullable', 'integer'], 'delivery_note_number' => ['nullable', 'string', 'max:100'],
            'received_at' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.now($this->settings->timezone())->toDateString()], 'note' => ['nullable', 'string', 'max:5000'],
            'lines' => ['nullable', 'array', 'max:200'], 'lines.*.id' => ['required', 'integer', 'distinct'],
            'lines.*.quantity' => ['required', 'numeric', 'decimal:0,4', 'min:0', 'max:99999999999'],
        ], attributes: [
            'type' => __('Jenis'), 'contract_term_id' => __('Termin'), 'delivery_note_number' => __('Nomor surat jalan'), 'received_at' => __('Tanggal terima'), 'note' => __('Catatan'), 'lines.*.quantity' => __('Jumlah'),
        ])->validate();
    }

    private function term(PurchaseOrder $order, int $id): ContractTerm
    {
        $this->modules->ensureEnabled(Module::Contract);

        return ContractTerm::query()->where('contract_id', $order->contract_id)->find($id) ?? throw ValidationException::withMessages(['contract_term_id' => __('Termin ini bukan bagian dari kontrak PO.')]);
    }

    /** Satu PO diterima per termin atau per jumlah, tidak dicampur, agar persentase termin selalu merujuk seluruh PO. */
    private function ensureSameBasis(PurchaseOrder $order, Receipt $receipt, ?ContractTerm $term): void
    {
        $others = $order->receipts()->where('status', '!=', ReceiptStatus::Cancelled)->when($receipt->exists, fn ($query) => $query->whereKeyNot($receipt->id));

        $hasTerms = (clone $others)->whereNotNull('contract_term_id')->exists();
        $hasQuantities = (clone $others)->whereNull('contract_term_id')->exists();

        if ($term !== null && $hasQuantities) {
            throw new BusinessRuleException(__('PO ini sudah diterima per jumlah, sehingga tidak dapat memakai termin.'));
        }

        // Setelah modul Kontrak dimatikan, sisa PO dilanjutkan per jumlah (K-22).
        if ($term === null && $hasTerms && ! $hasQuantities && $this->modules->isEnabled(Module::Contract)) {
            throw new BusinessRuleException(__('PO ini diterima per termin. Pilih terminnya.'));
        }

        if ($term !== null && (clone $others)->where('contract_term_id', $term->id)->exists()) {
            throw ValidationException::withMessages(['contract_term_id' => __('Termin :name sudah memiliki penerimaan.', ['name' => $term->name])]);
        }
    }

    /**
     * @param  array<int, PurchaseOrderItem>  $items
     * @param  array<int, array{id: int|string, quantity: string}>  $lines
     * @return array<int, string>
     */
    private function quantities(array $items, array $lines): array
    {
        $quantities = [];
        $errors = [];

        foreach ($lines as $index => $line) {
            $item = $items[(int) $line['id']] ?? throw new BusinessRuleException(__('Ada item yang bukan bagian dari PO ini.'));
            $quantity = (string) $line['quantity'];

            if (Quantity::compare($quantity, '0') === 0) {
                continue;
            }

            $problem = $this->decimalsProblem($item, $quantity, Quantity::subtract($item->quantity, $item->received_quantity));

            if ($problem !== null) {
                $errors["lines.{$index}.quantity"] = $problem;
            }

            // Yang datang boleh melebihi sisa, tetapi kelebihannya wajib ditolak saat pemeriksaan.
            $quantities[$item->id] = Quantity::add($quantity, '0');
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $quantities === [] ? throw ValidationException::withMessages(['lines' => __('Isi jumlah untuk minimal satu item.')]) : $quantities;
    }

    /**
     * @param  array<int, PurchaseOrderItem>  $items
     * @return array<int, string>
     */
    private function termQuantities(PurchaseOrder $order, ContractTerm $term, array $items, ?int $exceptId): array
    {
        $others = $order->receipts()->where('status', '!=', ReceiptStatus::Cancelled)->when($exceptId, fn ($query) => $query->whereKeyNot($exceptId))->get();
        $isLast = ContractTerm::query()->where('contract_id', $term->contract_id)->whereKeyNot($term->id)->whereNotIn('id', $others->pluck('contract_term_id'))->doesntExist();
        $taken = ReceiptItem::query()->whereIn('receipt_id', $others->pluck('id'))->get()->groupBy('po_item_id');
        $quantities = [];

        foreach ($items as $id => $item) {
            // Termin terakhir mengambil sisanya, sehingga jumlah semua termin tepat sama dengan PO.
            $quantity = $isLast
                ? ($taken->get($id)?->reduce(fn (string $left, ReceiptItem $row): string => Quantity::subtract($left, $row->quantity_accepted), $item->quantity) ?? $item->quantity)
                : Quantity::percentage($item->quantity, $term->percentage);

            if (Quantity::compare($quantity, '0') > 0) {
                $quantities[$id] = $quantity;
            }
        }

        return $quantities === [] ? throw new BusinessRuleException(__('Persentase termin ini terlalu kecil untuk jumlah pada PO.')) : $quantities;
    }
}
