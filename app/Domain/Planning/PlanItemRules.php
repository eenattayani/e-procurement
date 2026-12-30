<?php

namespace App\Domain\Planning;

use Illuminate\Validation\Rule;

/** Aturan isi item rencana. Sama untuk formulir dan impor Excel. */
final class PlanItemRules
{
    /** @return array<string, list<mixed>> */
    public static function rules(): array
    {
        return [
            'category_id' => ['required', 'integer', Rule::exists('categories', 'id')->where('is_active', true)],
            'name' => ['required', 'string', 'max:255'],
            'funding_source' => ['required', 'string', 'max:100'],
            'estimated_amount' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:9999999999999999'],
            'planned_month' => ['required', 'integer', 'between:1,12'],
        ];
    }

    /** @return array<string, string> */
    public static function attributes(): array
    {
        return [
            'category_id' => __('Kategori'), 'name' => __('Uraian'), 'funding_source' => __('Sumber anggaran'),
            'estimated_amount' => __('Estimasi'), 'planned_month' => __('Bulan'),
        ];
    }
}
