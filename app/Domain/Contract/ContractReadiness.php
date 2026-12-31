<?php

namespace App\Domain\Contract;

use App\Domain\Contract\Models\Contract;
use App\Domain\Contract\Models\ContractTerm;
use App\Support\CustomFields\CustomFieldDefinition;
use App\Support\CustomFields\CustomFieldType;
use App\Support\Money\Quantity;

/** Kelengkapan kontrak sebelum diajukan. */
class ContractReadiness
{
    /** @return list<string> */
    public function problems(Contract $contract): array
    {
        $total = $contract->terms()->get()->reduce(fn (string $sum, ContractTerm $term): string => Quantity::add($sum, $term->percentage), '0');

        return array_values(array_filter([
            Quantity::compare($total, '100') === 0 ? null : __('Total termin harus 100%. Saat ini :total%.', ['total' => Quantity::format($total)]),
            $contract->attachments()->doesntExist() ? __('Unggah dokumen kontrak.') : null,
            $contract->isPastEnd() ? __('Masa berlaku kontrak sudah lewat.') : null,
            ...$this->customFieldProblems($contract),
        ]));
    }

    /** @return list<string> */
    private function customFieldProblems(Contract $contract): array
    {
        $values = $contract->customFields();

        return CustomFieldDefinition::query()->activeFor($contract::customFieldEntity())->where('is_required', true)->get()
            ->filter(fn (CustomFieldDefinition $field): bool => $field->type === CustomFieldType::Checkbox ? ($values[$field->key] ?? null) !== true : blank($values[$field->key] ?? null))
            ->map(fn (CustomFieldDefinition $field): string => __('Isi :field.', ['field' => $field->label]))
            ->values()->all();
    }
}
