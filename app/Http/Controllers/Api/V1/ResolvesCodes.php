<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Api\ExactNumber;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Sistem lain merujuk master dengan kode, sedangkan Action memakai ID. */
trait ResolvesCodes
{
    /**
     * Mengganti `<nama>_code` menjadi `<nama>_id`. Kunci yang tidak dikirim tidak disentuh.
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, class-string<Model>>  $models
     * @return array<string, mixed>
     */
    private function resolveCodes(array $data, array $models): array
    {
        $errors = [];

        foreach ($models as $name => $model) {
            $code = $data["{$name}_code"] ?? null;

            if (array_key_exists("{$name}_code", $data)) {
                $data["{$name}_id"] = is_string($code) ? $model::query()->where('code', Str::upper(trim($code)))->value('id') : null;
            }

            if ($code !== null && $data["{$name}_id"] === null) {
                $errors["{$name}_code"] = [__('Kode ini tidak ditemukan.')];
            }

            unset($data["{$name}_code"]);
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $data;
    }

    /**
     * Galat dari Action menyebut `<nama>_id`, sedangkan pengirim hanya mengenal `<nama>_code`.
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    private function withCodeErrors(Closure $callback): mixed
    {
        try {
            return $callback();
        } catch (ValidationException $exception) {
            throw ValidationException::withMessages(collect($exception->errors())->mapWithKeys(
                fn (array $messages, string $key): array => [preg_replace('/_id$/', '_code', $key) => $messages],
            )->all());
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, string>  $labels
     */
    private function ensureExact(array $data, array $labels): void
    {
        Validator::make($data, array_map(fn (): array => ['nullable', new ExactNumber], $labels), attributes: $labels)->validate();
    }
}
