<?php

use App\Http\Controllers\BrandingController;
use App\Http\Controllers\FileDownloadController;
use Illuminate\Support\Facades\Route;

Route::view('/', 'home')->name('home');
Route::get('/branding/{asset}', BrandingController::class)->whereIn('asset', ['logo', 'favicon'])->name('branding');
Route::get('/files/{uuid}', FileDownloadController::class)->whereUuid('uuid')->middleware('throttle:120,1')->name('files.download');
