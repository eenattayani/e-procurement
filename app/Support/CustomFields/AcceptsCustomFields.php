<?php

namespace App\Support\CustomFields;

use Illuminate\Database\Eloquent\Relations\MorphMany;

/** Kontrak dokumen yang mendukung field tambahan. Implementasinya ada di HasCustomFields. */
interface AcceptsCustomFields
{
    public static function customFieldEntity(): CustomFieldEntity;

    /** @return MorphMany<CustomFieldValue, covariant \Illuminate\Database\Eloquent\Model> */
    public function customFieldValues(): MorphMany;

    /** @return array<string, string|bool|null> */
    public function customFields(): array;
}
