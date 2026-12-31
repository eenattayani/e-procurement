<?php

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Route;

/** Pesan halaman galat berasal dari Laravel, sehingga terjemahannya dijaga di lang/id.json. */
it('menampilkan halaman galat dalam bahasa Indonesia', function (Closure $fail, int $status, string $message) {
    config(['app.debug' => false]);
    Route::middleware('web')->get('/uji-galat', $fail);

    $this->get('/uji-galat')->assertStatus($status)->assertSee($message)
        ->assertDontSee(['unauthorized', 'Forbidden', 'Not Found', 'Page Expired', 'Server Error', 'Unavailable', 'Too Many']);
})->with([
    'tanpa izin' => [fn () => throw new AuthorizationException, 403, 'Anda tidak berhak membuka halaman ini'],
    'tidak ditemukan' => [fn () => abort(404), 404, 'Halaman tidak ditemukan'],
    'kedaluwarsa' => [fn () => abort(419), 419, 'Halaman kedaluwarsa'],
    'terlalu sering' => [fn () => abort(429), 429, 'Terlalu banyak permintaan'],
    'galat server' => [fn () => throw new RuntimeException('rahasia'), 500, 'Terjadi gangguan di server'],
    'pemeliharaan' => [fn () => abort(503), 503, 'Aplikasi sedang dalam pemeliharaan'],
]);
