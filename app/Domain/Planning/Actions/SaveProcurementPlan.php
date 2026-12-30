<?php

namespace App\Domain\Planning\Actions;

use App\Domain\Administration\Models\Division;
use App\Domain\Administration\Models\User;
use App\Domain\Planning\Enums\PlanStatus;
use App\Domain\Planning\Models\ProcurementPlan;
use App\Support\Audit\Audit;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Numbering\DocumentNumberGenerator;
use App\Support\Numbering\DocumentType;
use Illuminate\Support\Facades\Validator;

/** Membuat rencana untuk divisi pembuatnya, atau mengubah catatannya selama masih draft. */
class SaveProcurementPlan extends PlanAction
{
    public function __construct(private readonly DocumentNumberGenerator $numbers) {}

    /** @param array<string, mixed> $data */
    public function execute(User $actor, array $data, ?ProcurementPlan $plan = null): ProcurementPlan
    {
        $this->authorize($actor, $plan ? 'update' : 'create', $plan ?? ProcurementPlan::class);

        $validated = Validator::make($data, [
            'fiscal_year' => $plan === null ? ['required', 'integer', 'between:2000,2100'] : ['exclude'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ], attributes: ['fiscal_year' => __('Tahun'), 'notes' => __('Catatan')])->validate();

        return $this->transact($actor, function () use ($actor, $plan, $validated): ProcurementPlan {
            if ($plan !== null) {
                $plan = $this->lockDraft($plan);
                $plan->fill($validated)->save();

                return $plan;
            }

            // Mengunci divisi menyerialkan pembuatan, sehingga nomor revisi tidak bentrok.
            $division = Division::query()->lockForUpdate()->find($actor->division_id)
                ?? throw new BusinessRuleException(__('Akun Anda belum memiliki divisi. Hubungi administrator.'));

            $siblings = ProcurementPlan::query()->where(['division_id' => $division->id, 'fiscal_year' => $validated['fiscal_year']]);

            if ((clone $siblings)->whereIn('status', [PlanStatus::Draft, PlanStatus::Submitted, PlanStatus::Active])->exists()) {
                throw new BusinessRuleException(__('Divisi Anda sudah memiliki rencana tahun :year. Ubah lewat revisi.', ['year' => $validated['fiscal_year']]));
            }

            $plan = new ProcurementPlan($validated);
            $plan->forceFill([
                'division_id' => $division->id, 'revision' => (int) $siblings->max('revision') + 1, 'status' => PlanStatus::Draft, 'created_by' => $actor->id,
            ])->save();
            Audit::record('plan.created', $plan);
            $plan->forceFill(['number' => $this->numbers->next(DocumentType::Plan)])->save();

            return $plan;
        });
    }
}
