<?php

namespace App\Domain\Approval\Actions;

use App\Domain\Administration\Models\User;
use App\Domain\Approval\Enums\ApprovalDocumentType;
use App\Domain\Approval\Enums\ApproverType;
use App\Domain\Approval\Models\ApprovalRule;
use App\Domain\Approval\Models\ApprovalRuleStep;
use App\Support\Actions\Action;
use App\Support\Audit\Audit;
use App\Support\Money\Money;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Perubahan matriks hanya berlaku untuk pengajuan berikutnya. Dokumen berjalan memakai salinannya. */
class SaveApprovalRule extends Action
{
    /** @param array<string, mixed> $data */
    public function execute(User $actor, array $data, ?ApprovalRule $rule = null): ApprovalRule
    {
        $this->authorize($actor, $rule ? 'update' : 'create', $rule ?? ApprovalRule::class);
        $validated = $this->validate($data);

        return $this->transact($actor, function () use ($rule, $validated): ApprovalRule {
            // Mengunci seluruh aturan sejenis agar dua penyimpanan bersamaan tidak saling bertumpuk.
            $siblings = ApprovalRule::query()->where('document_type', $validated['document_type'])->lockForUpdate()->get();
            $rule = $rule === null ? new ApprovalRule : ApprovalRule::query()->with('steps')->lockForUpdate()->findOrFail($rule->id);
            $old = $rule->exists ? $this->describe($rule) : [];

            $rule->fill(collect($validated)->except('steps')->all());

            if ($rule->is_active) {
                $this->ensureNoOverlap($rule, $siblings->all());
            }

            $rule->save();
            $rule->steps()->delete();

            foreach (array_values($validated['steps']) as $index => $step) {
                $type = ApproverType::from($step['approver_type']);
                $rule->steps()->create([
                    'sequence' => $index + 1,
                    'approver_type' => $type,
                    'role_id' => $type === ApproverType::Role ? $step['role_id'] : null,
                    'user_id' => $type === ApproverType::User ? $step['user_id'] : null,
                    'sla_days' => $step['sla_days'] ?? null,
                ]);
            }

            $new = $this->describe($rule->load('steps'));

            if ($old !== $new) {
                Audit::record('approval_rule.steps_changed', $rule, ['steps' => $old], ['steps' => $new]);
            }

            return $rule;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function validate(array $data): array
    {
        $type = is_string($data['document_type'] ?? null) ? ApprovalDocumentType::tryFrom($data['document_type']) : ($data['document_type'] ?? null);

        if ($type instanceof ApprovalDocumentType) {
            $data['document_type'] = $type->value;
            $data = [...$data, ...($type->hasAmount() ? [] : ['min_amount' => '0', 'max_amount' => null]), ...($type->hasDivision() ? [] : ['division_id' => null])];
        }

        $data['min_amount'] = blank($data['min_amount'] ?? null) ? '0' : $data['min_amount'];
        $approvers = $type instanceof ApprovalDocumentType && ! $type->hasDivision() ? [ApproverType::Role, ApproverType::User] : ApproverType::cases();

        $validated = Validator::make($data, [
            'document_type' => ['required', Rule::enum(ApprovalDocumentType::class)],
            'name' => ['required', 'string', 'max:150'],
            'division_id' => ['nullable', 'integer', Rule::exists('divisions', 'id')],
            'min_amount' => ['required', 'numeric', 'decimal:0,2', 'between:0,9999999999999999'],
            'max_amount' => ['nullable', 'numeric', 'decimal:0,2', 'gt:min_amount', 'max:9999999999999999'],
            'is_active' => ['required', 'boolean'],
            'steps' => ['required', 'array', 'between:1,10'],
            'steps.*.approver_type' => ['required', Rule::enum(ApproverType::class)->only($approvers)],
            'steps.*.role_id' => ['nullable', 'required_if:steps.*.approver_type,role', 'integer', Rule::exists('roles', 'id')->where('guard_name', 'web')],
            'steps.*.user_id' => ['nullable', 'required_if:steps.*.approver_type,user', 'integer', Rule::exists('users', 'id')->where('is_active', true)],
            'steps.*.sla_days' => ['nullable', 'integer', 'between:1,60'],
        ], attributes: [
            'document_type' => __('Jenis dokumen'), 'name' => __('Nama aturan'), 'division_id' => __('Divisi'), 'min_amount' => __('Di atas nominal'),
            'max_amount' => __('Sampai nominal'), 'steps' => __('Tingkat'), 'steps.*.approver_type' => __('Penyetuju'), 'steps.*.role_id' => __('Peran'),
            'steps.*.user_id' => __('Pengguna'), 'steps.*.sla_days' => __('Batas waktu'),
        ])->validate();

        return ['division_id' => null, 'max_amount' => null, ...$validated];
    }

    /** @param array<ApprovalRule> $siblings */
    private function ensureNoOverlap(ApprovalRule $rule, array $siblings): void
    {
        foreach ($siblings as $other) {
            $isComparable = $other->is_active && $other->id !== $rule->id && $other->division_id === $rule->division_id;

            if ($isComparable && $this->startsBeforeEnd($rule, $other) && $this->startsBeforeEnd($other, $rule)) {
                throw ValidationException::withMessages(['min_amount' => __('Rentang nominal bertumpuk dengan aturan ":name".', ['name' => $other->name])]);
            }
        }
    }

    private function startsBeforeEnd(ApprovalRule $first, ApprovalRule $second): bool
    {
        return $second->max_amount === null || Money::of($first->min_amount)->compare(Money::of($second->max_amount)) < 0;
    }

    /** @return list<string> */
    private function describe(ApprovalRule $rule): array
    {
        return $rule->steps->map(fn (ApprovalRuleStep $step): string => $step->approverLabel().($step->sla_days === null ? '' : " ({$step->sla_days} hari)"))->values()->all();
    }
}
