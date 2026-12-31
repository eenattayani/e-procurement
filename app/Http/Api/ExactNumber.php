<?php

namespace App\Http\Api;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** Angka JSON berdesimal dibaca PHP sebagai bilangan pecahan biner, sehingga nominal harus dikirim sebagai teks atau bilangan bulat. */
class ExactNumber implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) && ! is_int($value)) {
            $fail(__('Kirim :attribute sebagai teks, misalnya "1250000.50".'));
        }
    }
}
