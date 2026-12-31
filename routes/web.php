<?php

use App\Filament\Install\InstallWizard;
use App\Http\Controllers\BrandingController;
use App\Http\Controllers\FileDownloadController;
use App\Http\Controllers\PurchaseOrderPdfController;
use App\Http\Controllers\VerifyPurchaseOrderController;
use Illuminate\Support\Facades\Route;

Route::view('/', 'home')->name('home');
// Terkunci permanen setelah instalasi selesai. Sebelum itu, semua halaman lain dialihkan ke sini.
Route::get('/install', InstallWizard::class)->middleware(['throttle:60,1', 'panel:admin'])->name('install');
Route::get('/branding/{asset}', BrandingController::class)->whereIn('asset', ['logo', 'favicon'])->name('branding');
Route::get('/files/{uuid}', FileDownloadController::class)->whereUuid('uuid')->middleware('throttle:120,1')->name('files.download');
Route::get('/purchase-orders/{order}/pdf', PurchaseOrderPdfController::class)->whereNumber('order')->middleware('throttle:60,1')->name('orders.pdf');
// Tujuan kode QR pada PDF. Terbuka untuk umum, dibatasi token acak dan jumlah permintaan.
Route::get('/verify/{token}', VerifyPurchaseOrderController::class)->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:30,1')->name('orders.verify');
