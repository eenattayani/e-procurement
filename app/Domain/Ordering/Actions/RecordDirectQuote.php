<?php

namespace App\Domain\Ordering\Actions;

use App\Domain\Administration\Models\User;
use App\Domain\Ordering\Models\DirectQuote;
use App\Domain\Requisition\Actions\SyncRequisitionProgress;
use App\Domain\Requisition\Enums\ProcurementMethod;
use App\Domain\Requisition\Models\PurchaseRequisition;
use App\Domain\Vendor\Models\Vendor;
use App\Support\Audit\Audit;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Files\StorePrivateFile;
use App\Support\Money\Money;
use App\Support\Settings\Settings;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/** Mencatat penawaran yang diterima petugas untuk pembelian langsung, beserta buktinya (K-11). */
class RecordDirectQuote extends OrderAction
{
    public function __construct(private readonly StorePrivateFile $storeFile, private readonly SyncRequisitionProgress $progress, private readonly Settings $settings) {}

    /** @param array<string, mixed> $data */
    public function execute(User $actor, PurchaseRequisition $requisition, array $data): DirectQuote
    {
        $this->authorize($actor, 'create', DirectQuote::class);
        $validated = Validator::make($data, [
            'vendor_id' => ['required', 'integer'],
            'amount' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:99999999999999'],
            'quoted_at' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.now($this->settings->timezone())->toDateString()],
            'note' => ['nullable', 'string', 'max:1000'],
            'file' => ['required', 'file'],
        ], attributes: ['vendor_id' => __('Vendor'), 'amount' => __('Nilai penawaran'), 'quoted_at' => __('Tanggal penawaran'), 'note' => __('Catatan'), 'file' => __('Berkas penawaran')])->validate();

        return $this->transact($actor, function () use ($actor, $requisition, $validated): DirectQuote {
            $requisition = PurchaseRequisition::query()->lockForUpdate()->findOrFail($requisition->id);
            $this->progress->ensureProcurable($requisition);

            if ($requisition->method !== ProcurementMethod::Direct) {
                throw new BusinessRuleException(__('Penawaran hanya dicatat untuk PR dengan metode pembelian langsung.'));
            }

            $vendor = Vendor::query()->find($validated['vendor_id']) ?? throw ValidationException::withMessages(['vendor_id' => __('Vendor tidak ditemukan.')]);
            $quote = $requisition->directQuotes()->make(collect($validated)->except('file')->all());
            $quote->forceFill(['recorded_by' => $actor->id])->save();
            /** @var UploadedFile $file */
            $file = $validated['file'];
            $this->storeFile->execute($actor, $file, 'direct_quote', $quote);
            Audit::record('requisition.quote_recorded', $requisition, properties: ['note' => $vendor->name.' ('.Money::of((string) $validated['amount'])->format().')']);

            return $quote;
        });
    }
}
