<?php

namespace App\Domain\Installation\Imports;

/** Satu kolom template Excel beserta petunjuk pengisiannya. */
final readonly class ImportColumn
{
    public function __construct(public string $label, public string $help, public string $example = '', public bool $isRequired = false) {}
}
