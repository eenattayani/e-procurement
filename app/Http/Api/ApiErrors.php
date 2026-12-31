<?php

namespace App\Http\Api;

use App\Support\Exceptions\BusinessRuleException;
use App\Support\Exceptions\ModuleDisabledException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/** Galat API berbentuk {message, errors?}. Nama kelas, SQL, dan rincian server tidak pernah ikut. */
final class ApiErrors
{
    public static function render(Throwable $exception, Request $request): ?JsonResponse
    {
        if (! $request->is('api', 'api/*')) {
            return null;
        }

        if ($exception instanceof ValidationException) {
            return self::respond(422, __('Data tidak valid.'), errors: $exception->errors());
        }

        if ($exception instanceof AuthenticationException) {
            return self::respond(401, __('Token tidak ada, salah, atau kedaluwarsa.'), ['WWW-Authenticate' => 'Bearer']);
        }

        if ($exception instanceof BusinessRuleException) {
            return self::respond(422, $exception->getMessage());
        }

        if ($exception instanceof UniqueConstraintViolationException) {
            return self::respond(409, __('Data ini baru saja dibuat oleh permintaan lain.'));
        }

        if (! $exception instanceof HttpExceptionInterface) {
            // Galat server tetap dicatat di log dan dijawab tanpa rincian.
            return self::respond(500, __('Terjadi kesalahan di server.'));
        }

        $status = $exception->getStatusCode();

        return self::respond($status, match (true) {
            $status === 401 => __('Token tidak ada, salah, atau kedaluwarsa.'),
            $status === 404 => $exception instanceof ModuleDisabledException ? $exception->getMessage() : __('Data tidak ditemukan.'),
            $status === 405 => __('Metode HTTP ini tidak didukung.'),
            $status === 413 => __('Berkas terlalu besar.'),
            $status === 429 => __('Terlalu banyak permintaan. Coba lagi setelah jeda pada header Retry-After.'),
            // Laravel memakai pesan Inggris ini bila Policy menolak tanpa pesan sendiri.
            $status === 403 && in_array($exception->getMessage(), ['', 'This action is unauthorized.'], true) => __('Akun pemilik token tidak memiliki izin untuk ini.'),
            $exception->getMessage() === '' => __('Permintaan tidak dapat diproses.'),
            default => $exception->getMessage(),
        }, $exception->getHeaders());
    }

    /**
     * @param  array<string, mixed>  $headers
     * @param  array<string, list<string>>  $errors
     */
    private static function respond(int $status, string $message, array $headers = [], array $errors = []): JsonResponse
    {
        return new JsonResponse(['message' => $message, ...($errors === [] ? [] : ['errors' => $errors])], $status, $headers);
    }
}
