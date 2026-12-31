<?php

namespace App\Domain\Approval\Actions;

use App\Domain\Administration\Models\User;
use App\Domain\Approval\Enums\ApprovalDocumentType;
use App\Domain\Approval\Models\ApprovalRequest;
use App\Domain\Approval\Models\ApprovalRule;
use App\Support\Actions\Action;
use App\Support\Money\Money;
use Illuminate\Validation\ValidationException;

/**
 * Mengganti seluruh matriks sekaligus, untuk wizard instalasi dan impor profil. Aturan lama yang rentangnya sama diperbarui.
 * Sisanya dihapus bila belum pernah dipakai, atau dinonaktifkan bila sudah.
 */
class ReplaceApprovalRules extends Action
{
    public function __construct(private readonly SaveApprovalRule $save) {}

    /**
     * @param  list<array<string, mixed>>  $rules
     * @return array{created: int, updated: int, removed: int}
     */
    public function execute(User $actor, array $rules): array
    {
        $this->authorize($actor, 'create', ApprovalRule::class);

        if ($rules === []) {
            throw ValidationException::withMessages(['rules' => __('Matriks persetujuan tidak boleh kosong.')]);
        }

        return $this->transact($actor, function () use ($actor, $rules): array {
            // Bila rentangnya sama, aturan aktif didahulukan daripada yang nonaktif.
            $existing = ApprovalRule::query()->orderBy('is_active')->orderBy('id')->lockForUpdate()->get()->keyBy(fn (ApprovalRule $rule): string => $this->fingerprint($rule->only(['document_type', 'division_id', 'min_amount', 'max_amount'])));
            $matches = array_map(fn (array $rule): ?ApprovalRule => $existing->pull($this->fingerprint($rule)), $rules);

            // Yang tidak dipakai lagi disingkirkan lebih dulu agar rentangnya tidak dianggap bertumpuk.
            foreach ($existing as $rule) {
                $this->remove($rule);
            }

            $created = 0;

            foreach ($rules as $index => $rule) {
                try {
                    $this->save->execute($actor, ['is_active' => true, ...$rule], $matches[$index]);
                } catch (ValidationException $exception) {
                    throw ValidationException::withMessages(collect($exception->errors())->mapWithKeys(fn (array $messages, string $key): array => ["rules.{$index}.{$key}" => $messages])->all());
                }

                $created += $matches[$index] === null ? 1 : 0;
            }

            return ['created' => $created, 'updated' => count($rules) - $created, 'removed' => $existing->count()];
        });
    }

    private function remove(ApprovalRule $rule): void
    {
        if (ApprovalRequest::query()->where('document_type', $rule->document_type)->where('rule_snapshot->rule_id', $rule->id)->exists()) {
            $rule->fill(['is_active' => false])->save();

            return;
        }

        $rule->steps()->delete();
        $rule->delete();
    }

    /** @param array<string, mixed> $rule */
    private function fingerprint(array $rule): string
    {
        $type = $rule['document_type'] ?? null;
        $amount = fn (mixed $value): string => is_scalar($value) && preg_match('/^\d{1,16}(\.\d+)?$/', (string) $value) === 1 ? Money::of((string) $value)->amount : '';

        return implode('|', [
            $type instanceof ApprovalDocumentType ? $type->value : (is_scalar($type) ? $type : ''),
            is_scalar($rule['division_id'] ?? null) ? $rule['division_id'] : '',
            $amount(blank($rule['min_amount'] ?? null) ? '0' : $rule['min_amount']), $amount($rule['max_amount'] ?? null),
        ]);
    }
}
