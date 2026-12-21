<?php

use App\Http\Controllers\Api\LacakApiController;
use App\Http\Controllers\Api\LayananApiController;
use App\Http\Controllers\Api\PengajuanApiController;
use App\Http\Controllers\Web\UnggahController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::get('/layanan', [LayananApiController::class, 'index'])->name('api.layanan.index');
    Route::get('/layanan/{slug}', [LayananApiController::class, 'show'])->name('api.layanan.show');

    Route::post('/layanan/{slug}/unggah', [UnggahController::class, 'store'])
        ->middleware('throttle:unggah')->name('api.unggah');

    Route::post('/layanan/{slug}/pengajuan', [PengajuanApiController::class, 'store'])
        ->middleware('throttle:ajukan')->name('api.pengajuan.store');

    Route::post('/lacak', LacakApiController::class)
        ->middleware('throttle:lacak')->name('api.lacak');
});