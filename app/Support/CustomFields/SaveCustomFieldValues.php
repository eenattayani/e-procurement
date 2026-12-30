<?php

namespace App\Support\CustomFields;

use App\Support\Actions\Action;
use App\Support\Audit\Audit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Facades\Validator;

class SaveCustomFieldValues extends Action
{
    /**
     * @param  array<string, mixed>  $input  Kode field dan nilainya
     */
    public function execute(Authenticatable $actor, Model&AcceptsCustomFields $entity, array $input): void
    {
        $this->authorize($actor, 'update', $entity);

        $definitions = CustomFieldDefinition::query()->activeFor($entity::customFieldEntity())->get()->keyBy('key');

        // Awalan mencegah kode field bentrok dengan input lain dan menyamakan kunci pesan galat dengan formulir.
        $validated = Validator::make(
            ['custom_fields' => $input],
            $definitions->mapWithKeys(fn (CustomFieldDefinition $field): array => ["custom_fields.{$field->key}" => $field->rules()])->all(),
            attributes: $definitions->mapWithKeys(fn (CustomFieldDefinition $field): array => ["custom_fields.{$field->key}" => $field->label])->all(),
        )->validate()['custom_fields'] ?? [];

        $this->transact($actor, function () use ($entity, $definitions, $validated): void {
            $before = $entity->customFields();

            foreach ($definitions as $key => $definition) {
                if (! array_key_exists($key, $validated)) {
                    continue;
                }

                CustomFieldValue::query()->updateOrCreate(
                    ['definition_id' => $definition->id, 'entity_type' => $entity->getMorphClass(), 'entity_id' => $entity->getKey()],
                    [$definition->type->column() => $validated[$key]],
                );
            }

            $after = $entity->customFields();

            if ($after !== $before) {
                Audit::record('custom_fields.updated', $entity, $before, $after);
            }
        });
    }
}
