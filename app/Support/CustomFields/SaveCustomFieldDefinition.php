<?php

namespace App\Support\CustomFields;

use App\Domain\Administration\Models\User;
use App\Support\Actions\Action;
use App\Support\Exceptions\BusinessRuleException;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class SaveCustomFieldDefinition extends Action
{
    /** @param array<string, mixed> $data */
    public function execute(User $actor, array $data, ?CustomFieldDefinition $definition = null): CustomFieldDefinition
    {
        $this->authorize($actor, $definition ? 'update' : 'create', $definition ?? CustomFieldDefinition::class);

        $definition ??= new CustomFieldDefinition;
        $data = array_merge($definition->only($definition->getFillable()), $data);

        $validated = Validator::make($data, [
            'entity' => ['required', Rule::enum(CustomFieldEntity::class)],
            'key' => ['required', 'string', 'max:50', 'regex:/^[a-z][a-z0-9_]*$/', Rule::unique(CustomFieldDefinition::class, 'key')->where('entity', $data['entity'] ?? null)->ignore($definition)],
            'label' => ['required', 'string', 'max:100'],
            'type' => ['required', Rule::enum(CustomFieldType::class)],
            'options' => [Rule::requiredIf(fn (): bool => $this->isSelect($data['type'] ?? null)), 'nullable', 'array', 'max:100'],
            'options.*' => ['required', 'string', 'max:100', 'distinct'],
            'is_required' => ['nullable', 'boolean'],
            'show_in_export' => ['nullable', 'boolean'],
            'sort' => ['nullable', 'integer', 'between:0,999'],
            'is_active' => ['nullable', 'boolean'],
        ], attributes: ['entity' => __('Dokumen'), 'key' => __('Kode'), 'label' => __('Label'), 'type' => __('Jenis'), 'options' => __('Pilihan')])->validate();

        return $this->transact($actor, function () use ($definition, $validated): CustomFieldDefinition {
            $definition->fill([
                ...$validated,
                'options' => $this->isSelect($validated['type']) ? array_values($validated['options'] ?? []) : null,
                'is_required' => $validated['is_required'] ?? false,
                'show_in_export' => $validated['show_in_export'] ?? true,
                'sort' => $validated['sort'] ?? 0,
                'is_active' => $validated['is_active'] ?? true,
            ]);

            if ($definition->exists && $definition->isDirty(['entity', 'key', 'type']) && $definition->values()->exists()) {
                throw new BusinessRuleException(__('Dokumen, kode, dan jenis tidak dapat diubah karena field sudah berisi data. Nonaktifkan field ini lalu buat yang baru.'));
            }

            $definition->save();

            return $definition;
        });
    }

    private function isSelect(mixed $type): bool
    {
        return $type === CustomFieldType::Select || $type === CustomFieldType::Select->value;
    }
}
