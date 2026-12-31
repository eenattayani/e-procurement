<?php

namespace App\Domain\Contract\Actions;

use App\Domain\Administration\Models\User;
use App\Domain\Approval\DocumentContributors;
use App\Domain\Contract\Enums\ContractStatus;
use App\Domain\Contract\Enums\TermStatus;
use App\Domain\Contract\Models\Contract;
use App\Domain\Contract\Models\ContractObligation;
use App\Domain\Contract\Models\ContractTerm;
use App\Domain\Contract\TermAmounts;
use App\Domain\Evaluation\Enums\AwardStatus;
use App\Domain\Evaluation\Models\Award;
use App\Domain\Vendor\Models\Vendor;
use App\Domain\Vendor\VendorEligibility;
use App\Support\Audit\Audit;
use App\Support\CustomFields\SaveCustomFieldValues;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Money\Money;
use App\Support\Numbering\DocumentNumberGenerator;
use App\Support\Numbering\DocumentType;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/** Membuat dan mengubah draft kontrak. Total persentase termin baru wajib 100% saat diajukan. */
class SaveContract extends ContractAction
{
    public function __construct(
        private readonly VendorEligibility $eligibility,
        private readonly TermAmounts $amounts,
        private readonly SaveCustomFieldValues $saveCustomFields,
        private readonly DocumentNumberGenerator $numbers,
        private readonly DocumentContributors $contributors,
    ) {}

    /** @param array<string, mixed> $data */
    public function execute(User $actor, array $data, ?Contract $contract = null): Contract
    {
        $this->authorize($actor, $contract === null ? 'create' : 'update', $contract ?? Contract::class);
        $validated = $this->validate($data);

        return $this->transact($actor, function () use ($actor, $data, $validated, $contract): Contract {
            $isNew = $contract === null;
            $contract = $isNew ? $this->start($actor, $validated) : $this->lock($contract, ContractStatus::Draft);

            if (! $isNew && isset($data['lock_version']) && (int) $data['lock_version'] !== $contract->lock_version) {
                throw new BusinessRuleException(__('Kontrak ini sudah diubah di jendela lain. Muat ulang halaman sebelum menyimpan.'));
            }

            $contract->fill(collect($validated)->only($contract->getFillable())->all())
                ->forceFill(['current_value' => $validated['value'], 'lock_version' => $contract->lock_version + 1])->save();
            $this->storeTerms($contract, array_values($validated['terms']));
            $this->storeObligations($contract, array_values($validated['obligations'] ?? []));

            if (is_array($data['custom_fields'] ?? null)) {
                $this->saveCustomFields->execute($actor, $contract, $data['custom_fields']);
            }

            if ($isNew) {
                $contract->forceFill(['number' => $this->numbers->next(DocumentType::Contract)])->save();
                Audit::record('contract.created', $contract);
            }

            $this->contributors->record($actor, $contract);

            return $contract->unsetRelations();
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function validate(array $data): array
    {
        return Validator::make($data, [
            'award_id' => ['nullable', 'integer'], 'vendor_id' => ['nullable', 'integer'],
            'title' => ['required', 'string', 'max:255'], 'value' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:9999999999999999'],
            'starts_at' => ['required', 'date_format:Y-m-d'], 'ends_at' => ['required', 'date_format:Y-m-d', 'after_or_equal:starts_at'], 'description' => ['nullable', 'string', 'max:10000'],
            'terms' => ['required', 'array', 'min:1', 'max:60'], 'terms.*.name' => ['required', 'string', 'max:255'],
            'terms.*.percentage' => ['required', 'numeric', 'decimal:0,4', 'gt:0', 'max:100'],
            'obligations' => ['nullable', 'array', 'max:100'], 'obligations.*.description' => ['required', 'string', 'max:1000'], 'obligations.*.due_at' => ['nullable', 'date_format:Y-m-d'],
        ], attributes: [
            'award_id' => __('Pemenang'), 'vendor_id' => __('Vendor'), 'title' => __('Judul'), 'value' => __('Nilai kontrak'), 'starts_at' => __('Mulai'), 'ends_at' => __('Berakhir'), 'description' => __('Uraian'),
            'terms' => __('Termin'), 'terms.*.name' => __('Nama termin'), 'terms.*.percentage' => __('Persentase'), 'obligations.*.description' => __('Kewajiban'), 'obligations.*.due_at' => __('Batas waktu'),
        ])->validate();
    }

    /** @param array<string, mixed> $validated */
    private function start(User $actor, array $validated): Contract
    {
        $contract = (new Contract)->forceFill(['status' => ContractStatus::Draft, 'created_by' => $actor->id]);

        if (isset($validated['award_id'])) {
            $award = Award::query()->with(['package', 'vendor'])->lockForUpdate()->find((int) $validated['award_id']);

            // Kontrak tidak pernah mendahului penetapan pemenang atau masa sanggah.
            if ($award?->vendor === null || $award->status !== AwardStatus::Approved || $award->package?->status !== $award->package?->type->orderableStatus()) {
                throw ValidationException::withMessages(['award_id' => __('Kontrak baru dapat dibuat setelah pemenang disetujui dan tendernya selesai.')]);
            }

            if (Contract::query()->where('award_id', $award->id)->whereNotIn('status', [ContractStatus::Cancelled, ContractStatus::Terminated])->exists()) {
                throw ValidationException::withMessages(['award_id' => __('Pemenang ini sudah memiliki kontrak.')]);
            }

            $this->eligibility->ensureEligible($award->vendor);

            return $contract->forceFill(['award_id' => $award->id, 'vendor_id' => $award->vendor_id]);
        }

        $vendor = Vendor::query()->find((int) ($validated['vendor_id'] ?? 0)) ?? throw ValidationException::withMessages(['vendor_id' => __('Pilih vendor.')]);
        $this->eligibility->ensureEligible($vendor);

        return $contract->forceFill(['vendor_id' => $vendor->id]);
    }

    /** @param list<array{name: string, percentage: string}> $rows */
    private function storeTerms(Contract $contract, array $rows): void
    {
        $contract->terms()->delete();
        $terms = collect($rows)->map(fn (array $row, int $index): ContractTerm => $contract->terms()->make([
            'sequence' => $index + 1, 'name' => $row['name'], 'percentage' => (string) $row['percentage'],
        ])->forceFill(['status' => TermStatus::Pending]));
        $this->amounts->apply(Money::of($contract->value), $terms);
        $terms->each(fn (ContractTerm $term) => $term->save());
    }

    /** @param list<array{description: string, due_at?: string|null}> $rows */
    private function storeObligations(Contract $contract, array $rows): void
    {
        $contract->obligations()->delete();
        collect($rows)->each(fn (array $row, int $index): ContractObligation => $contract->obligations()->create([
            'sequence' => $index + 1, 'description' => $row['description'], 'due_at' => $row['due_at'] ?? null,
        ]));
    }
}
