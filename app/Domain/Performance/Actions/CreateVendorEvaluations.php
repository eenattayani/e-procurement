<?php

namespace App\Domain\Performance\Actions;

use App\Domain\Administration\Models\User;
use App\Domain\Performance\Enums\EvaluationStatus;
use App\Domain\Performance\EvaluationPeriod;
use App\Domain\Performance\Models\PerformanceCriterion;
use App\Domain\Performance\Models\VendorEvaluation;
use App\Domain\Performance\Models\VendorEvaluationScore;
use App\Domain\Performance\PerformanceMetrics;
use App\Domain\Vendor\Models\Vendor;
use App\Support\Audit\Audit;
use App\Support\Exceptions\BusinessRuleException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/** Membuat draft scorecard beserta nilai usulannya, untuk satu vendor atau semua vendor yang bertransaksi pada periode itu. */
class CreateVendorEvaluations extends PerformanceAction
{
    public function __construct(private readonly PerformanceMetrics $metrics) {}

    /**
     * @param  array<string, mixed>  $data
     * @return Collection<int, VendorEvaluation> Yang baru dibuat. Vendor yang sudah dinilai dilewati
     */
    public function execute(User $actor, array $data): Collection
    {
        $this->authorize($actor, 'create', VendorEvaluation::class);

        $validated = Validator::make($data, [
            'period' => ['required', 'string', Rule::in(array_keys(EvaluationPeriod::options()))],
            'vendor_id' => ['nullable', 'integer', Rule::exists('vendors', 'id')],
        ], ['period.in' => __('Pilih periode yang sudah berakhir.')], ['period' => __('Periode'), 'vendor_id' => __('Vendor')])->validate();

        $period = EvaluationPeriod::parse($validated['period']);
        $vendorId = $validated['vendor_id'] ?? null;

        return $this->transact($actor, function () use ($actor, $period, $vendorId): Collection {
            // Mengunci kriteria menyerialkan pembuatan, sehingga vendor yang sama tidak dibuat dua kali.
            $criteria = PerformanceCriterion::query()->scopes('active')->lockForUpdate()->get();

            if ($criteria->isEmpty()) {
                throw new BusinessRuleException(__('Belum ada kriteria penilaian. Hubungi administrator.'));
            }

            $vendors = $this->metrics->vendors($period)->when($vendorId, fn ($query) => $query->whereKey($vendorId))->orderBy('name')->get();

            if ($vendors->isEmpty()) {
                throw new BusinessRuleException($vendorId === null
                    ? __('Tidak ada vendor yang bertransaksi pada :period.', ['period' => $period->label()])
                    : __('Vendor ini tidak memiliki PO atau pengiriman pada :period.', ['period' => $period->label()]));
            }

            $pending = $vendors->whereNotIn('id', VendorEvaluation::query()->where('period', $period->key())->pluck('vendor_id')->all());

            if ($pending->isEmpty()) {
                throw new BusinessRuleException($vendorId === null
                    ? __('Semua vendor yang bertransaksi pada :period sudah memiliki penilaian.', ['period' => $period->label()])
                    : __('Vendor ini sudah memiliki penilaian :period.', ['period' => $period->label()]));
            }

            return (new Collection($pending->map(fn (Vendor $vendor): VendorEvaluation => $this->create($actor, $vendor, $period, $criteria))->all()))->values();
        });
    }

    /** @param Collection<int, PerformanceCriterion> $criteria */
    private function create(User $actor, Vendor $vendor, EvaluationPeriod $period, Collection $criteria): VendorEvaluation
    {
        $evaluation = (new VendorEvaluation)->forceFill([
            'vendor_id' => $vendor->id, 'period' => $period->key(), 'period_start' => $period->start()->toDateString(), 'period_end' => $period->end()->toDateString(),
            'status' => EvaluationStatus::Draft, 'created_by' => $actor->id, 'assessed_by' => $actor->id,
        ]);
        $evaluation->save();

        foreach ($criteria as $criterion) {
            $suggestion = $this->metrics->suggest($criterion->source, $vendor, $period);
            $evaluation->scores()->save((new VendorEvaluationScore)->forceFill([
                'criterion_id' => $criterion->id, 'name' => $criterion->name, 'weight' => $criterion->weight, 'source' => $criterion->source, 'sequence' => $criterion->sequence,
                'suggested_score' => $suggestion['score'], 'suggestion_basis' => $suggestion['basis'], 'score' => $suggestion['score'],
            ]));
        }

        Audit::record('evaluation.created', $evaluation);

        return $evaluation;
    }
}
