<?php

namespace App\Domain\Installation\Profile;

use App\Domain\Installation\Enums\ProfileSection;

/** Perubahan nyata per bagian, dihitung dari keadaan sebelum dan sesudah penerapan. */
final class ProfileReport
{
    /** @var array<string, array{added: list<string>, changed: list<string>, removed: list<string>}> */
    public array $changes = [];

    /** @var list<string> Hal yang dilewati */
    public array $notes = [];

    public function __construct(public readonly string $appVersion) {}

    public function note(ProfileSection $section, string $message): void
    {
        $this->notes[] = $section->label().': '.$message;
    }

    /**
     * @param  array<string, array{label: string, data: mixed}>  $before
     * @param  array<string, array{label: string, data: mixed}>  $after
     */
    public function compare(ProfileSection $section, array $before, array $after): void
    {
        $labels = fn (array $rows): array => array_column($rows, 'label');

        $this->changes[$section->value] = [
            'added' => $labels(array_diff_key($after, $before)),
            'changed' => $labels(array_filter($after, fn (array $row, string $key): bool => isset($before[$key]) && $before[$key] !== $row, ARRAY_FILTER_USE_BOTH)),
            'removed' => $labels(array_diff_key($before, $after)),
        ];
    }

    public function isEmpty(): bool
    {
        return array_filter($this->changes, fn (array $change): bool => array_filter($change) !== []) === [];
    }
}
