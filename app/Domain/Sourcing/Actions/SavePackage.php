<?php

namespace App\Domain\Sourcing\Actions;

use App\Domain\Administration\Models\User;
use App\Domain\Approval\DocumentContributors;
use App\Domain\Evaluation\Actions\AssignEvaluators;
use App\Domain\Evaluation\Enums\AwardMode;
use App\Domain\Evaluation\Enums\CriterionStage;
use App\Domain\Evaluation\Enums\EvaluationMethod;
use App\Domain\Evaluation\Models\EvaluationCriterion;
use App\Domain\Sourcing\Enums\SourcingStatus;
use App\Domain\Sourcing\Enums\SourcingType;
use App\Domain\Sourcing\Models\SourcingPackage;
use App\Domain\Sourcing\Models\SourcingParticipant;
use App\Domain\Sourcing\SourcingAllocation;
use App\Domain\Sourcing\VendorInvitation;
use App\Domain\Vendor\Models\Vendor;
use App\Support\Audit\Audit;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Numbering\DocumentNumberGenerator;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/** Membuat atau mengubah RFQ selama draft. Tender memakai turunannya, SaveTender. Setelah dipublikasikan, isi, bobot, dan kriterianya terkunci. */
class SavePackage extends SourcingAction
{
    public function __construct(
        private readonly SourcingAllocation $allocation,
        private readonly VendorInvitation $invitation,
        private readonly AssignEvaluators $assignEvaluators,
        private readonly DocumentNumberGenerator $numbers,
        private readonly DocumentContributors $contributors,
    ) {}

    /** @param array<string, mixed> $data */
    public function execute(User $actor, array $data, ?SourcingPackage $package = null, ?SourcingPackage $parent = null): SourcingPackage
    {
        $this->authorize($actor, $package ? 'update' : 'create', $package ?? SourcingPackage::class);
        $validated = $this->validate($this->normalize($data));

        return $this->transact($actor, function () use ($actor, $data, $validated, $package, $parent): SourcingPackage {
            $isNew = $package === null;

            if ($isNew) {
                $package = (new SourcingPackage)->forceFill(['type' => $this->type(), 'status' => SourcingStatus::Draft, 'created_by' => $actor->id, 'parent_package_id' => $parent?->id]);
            } else {
                $package = $this->lock($package, SourcingStatus::Draft);

                if ($package->type !== $this->type()) {
                    throw new BusinessRuleException(__('Jenis paket tidak dapat diubah.'));
                }

                if (isset($data['lock_version']) && (int) $data['lock_version'] !== $package->lock_version) {
                    throw new BusinessRuleException(__('Paket ini sudah diubah di jendela lain. Muat ulang halaman sebelum menyimpan.'));
                }
            }

            $isLowestPrice = $validated['evaluation_method'] === EvaluationMethod::LowestPrice->value;
            $technicalWeight = $isLowestPrice ? '0' : (string) $validated['technical_weight'];
            $package->fill([
                ...collect($validated)->only(['title', 'description', 'evaluation_method', 'technical_minimum', 'award_mode'])->all(),
                'submission_deadline' => isset($validated['submission_deadline']) ? Date::parse($validated['submission_deadline'])->utc() : null,
                'technical_weight' => $technicalWeight, 'price_weight' => bcsub('100', $technicalWeight, 4),
            ])->forceFill([...$this->attributes($validated), 'lock_version' => $package->lock_version + 1])->save();

            if ($isNew) {
                $package->forceFill(['number' => $this->numbers->next($this->type()->documentType())])->save();
                Audit::record('sourcing.created', $package, properties: $parent === null ? [] : ['note' => __(':type ulang dari :number', ['type' => $this->type()->label(), 'number' => $parent->number])]);
            }

            $this->syncItems($package, array_values(array_map(intval(...), $validated['pr_item_ids'])));
            $this->syncCriteria($package, $validated);
            $this->syncParticipants($package, array_values(array_map(intval(...), $validated['vendor_ids'] ?? [])));
            $this->assignEvaluators->execute($actor, $package, array_values(array_map(intval(...), $validated['evaluator_ids'] ?? [])), isset($validated['chair_id']) ? (int) $validated['chair_id'] : null);
            $this->saveDetails($package, $validated);

            $this->contributors->record($actor, $package);

            return $package->unsetRelations();
        });
    }

    protected function type(): SourcingType
    {
        return SourcingType::Rfq;
    }

    /** @return array<string, list<mixed>> */
    protected function rules(): array
    {
        return [];
    }

    /** @return array<string, string> */
    protected function labels(): array
    {
        return [];
    }

    /**
     * Kolom paket yang hanya diisi jenis tertentu.
     *
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    protected function attributes(array $validated): array
    {
        return [];
    }

    /** @param array<string, mixed> $validated */
    protected function saveDetails(SourcingPackage $package, array $validated): void {}

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function normalize(array $data): array
    {
        return array_map(fn (mixed $value): mixed => $value instanceof \BackedEnum ? $value->value : $value, $data);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function validate(array $data): array
    {
        return Validator::make($data, [
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:10000'],
            'submission_deadline' => ['nullable', 'date'],
            'evaluation_method' => ['required', Rule::enum(EvaluationMethod::class)],
            'technical_weight' => ['required_if:evaluation_method,weighted', 'nullable', 'numeric', 'decimal:0,2', 'between:0,100'],
            'technical_minimum' => ['required', 'numeric', 'decimal:0,2', 'between:0,100'],
            'award_mode' => ['required', Rule::enum(AwardMode::class)],
            'pr_item_ids' => ['required', 'array', 'min:1', 'max:200'],
            'pr_item_ids.*' => ['integer', 'distinct'],
            'vendor_ids' => ['nullable', 'array', 'max:100'],
            'vendor_ids.*' => ['integer', 'distinct'],
            'evaluator_ids' => ['nullable', 'array', 'max:20'],
            'evaluator_ids.*' => ['integer', 'distinct'],
            'administrative_criteria' => ['nullable', 'array', 'max:30'],
            'administrative_criteria.*.name' => ['required', 'string', 'max:255'],
            'technical_criteria' => ['nullable', 'array', 'max:30'],
            'technical_criteria.*.name' => ['required', 'string', 'max:255'],
            'technical_criteria.*.weight' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:100'],
            ...$this->rules(),
        ], attributes: [
            ...$this->labels(),
            'title' => __('Judul'), 'description' => __('Keterangan'), 'submission_deadline' => __('Batas waktu penawaran'), 'evaluation_method' => __('Metode evaluasi'),
            'technical_weight' => __('Bobot teknis'), 'technical_minimum' => __('Nilai teknis minimum'), 'award_mode' => __('Penetapan pemenang'), 'pr_item_ids' => __('Item PR'),
            'vendor_ids' => __('Vendor'), 'evaluator_ids' => __('Evaluator'), 'administrative_criteria.*.name' => __('Kriteria'), 'technical_criteria.*.name' => __('Kriteria'), 'technical_criteria.*.weight' => __('Bobot'),
        ])->validate();
    }

    /** @param list<int> $prItemIds */
    private function syncItems(SourcingPackage $package, array $prItemIds): void
    {
        $current = $package->sources()->pluck('pr_item_id')->map(intval(...))->sort()->values()->all();

        if ($current === collect($prItemIds)->sort()->values()->all()) {
            return;
        }

        $this->allocation->clear($package);
        $this->allocation->fill($package, $prItemIds);
    }

    /** @param array<string, mixed> $validated */
    private function syncCriteria(SourcingPackage $package, array $validated): void
    {
        $rows = [
            ...array_map(fn (array $row): array => ['stage' => CriterionStage::Administrative, 'name' => $row['name'], 'weight' => null], array_values($validated['administrative_criteria'] ?? [])),
            ...array_map(fn (array $row): array => ['stage' => CriterionStage::Technical, 'name' => $row['name'], 'weight' => bcadd((string) $row['weight'], '0', 4)], array_values($validated['technical_criteria'] ?? [])),
        ];
        $existing = $package->criteria()->get()->values();

        foreach ($rows as $index => $row) {
            ($existing->get($index) ?? $package->criteria()->make())->fill([...$row, 'sequence' => $index + 1])->save();
        }

        $existing->slice(count($rows))->each(fn (EvaluationCriterion $criterion) => $criterion->delete());
    }

    /** @param list<int> $vendorIds */
    private function syncParticipants(SourcingPackage $package, array $vendorIds): void
    {
        $existing = $package->participants()->get()->toBase()->keyBy('vendor_id');
        $existing->except($vendorIds)->each(fn (SourcingParticipant $participant) => $participant->delete());
        $categories = array_values($package->items()->pluck('category_id')->unique()->map(intval(...))->all());

        foreach ($vendorIds as $vendorId) {
            $vendor = Vendor::query()->find($vendorId) ?? throw new BusinessRuleException(__('Vendor tidak ditemukan.'));
            $this->invitation->ensureInvitable($vendor, $categories);

            if (! $existing->has($vendorId)) {
                $package->participants()->create(['vendor_id' => $vendorId]);
            }
        }
    }
}
