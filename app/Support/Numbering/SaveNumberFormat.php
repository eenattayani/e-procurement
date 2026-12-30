<?php

namespace App\Support\Numbering;

use App\Domain\Administration\Models\User;
use App\Support\Actions\Action;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator as ValidatorInstance;

class SaveNumberFormat extends Action
{
    /** @param array{pattern: mixed, reset_period: mixed, padding: mixed} $data */
    public function execute(User $actor, DocumentNumberFormat $format, array $data): DocumentNumberFormat
    {
        $this->authorize($actor, 'update', $format);

        $validated = Validator::make($data, [
            'pattern' => ['required', 'string', 'max:60', 'regex:/^[A-Za-z0-9\/\-._{}]+$/'],
            'reset_period' => ['required', Rule::enum(ResetPeriod::class)],
            'padding' => ['required', 'integer', 'between:3,10'],
        ], attributes: ['pattern' => __('Format'), 'reset_period' => __('Reset'), 'padding' => __('Jumlah digit')])
            ->after(fn (ValidatorInstance $validator) => $this->validatePattern($validator))
            ->validate();

        return $this->transact($actor, function () use ($format, $validated): DocumentNumberFormat {
            $format->fill($validated)->save();

            return $format;
        });
    }

    private function validatePattern(ValidatorInstance $validator): void
    {
        $pattern = $validator->getData()['pattern'] ?? null;
        $period = $validator->getData()['reset_period'] ?? null;

        if (! is_string($pattern)) {
            return;
        }

        $period = $period instanceof ResetPeriod ? $period : ResetPeriod::tryFrom((string) $period);

        if (preg_match('/[{}]/', str_replace(['{YYYY}', '{YY}', '{MM}', '{SEQ}'], '', $pattern)) === 1) {
            $validator->errors()->add('pattern', __('Kode yang tersedia hanya {YYYY}, {YY}, {MM}, dan {SEQ}.'));
        }

        if (substr_count($pattern, '{SEQ}') !== 1) {
            $validator->errors()->add('pattern', __('Format wajib memuat tepat satu {SEQ}.'));
        }

        $hasYear = str_contains($pattern, '{YYYY}') || str_contains($pattern, '{YY}');

        if ($period !== ResetPeriod::Never && ! $hasYear) {
            $validator->errors()->add('pattern', __('Format wajib memuat tahun bila nomor direset.'));
        }

        if ($period === ResetPeriod::Monthly && ! str_contains($pattern, '{MM}')) {
            $validator->errors()->add('pattern', __('Format wajib memuat bulan bila nomor direset bulanan.'));
        }
    }
}
