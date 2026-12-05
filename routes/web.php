<?php

use App\Http\Controllers\Web\BerandaController;
use App\Http\Controllers\Web\LayananController;
use App\Http\Controllers\Web\PengajuanController;
use App\Http\Controllers\Web\UnggahController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Petugas\DokumenUnduhController;

Route::get('/', BerandaController::class)->name('beranda');

Route::get('/layanan', [LayananController::class, 'index'])->name('layanan.index');
Route::get('/layanan/{slug}', [LayananController::class, 'show'])->name('layanan.show');

Route::get('/layanan/{slug}/ajukan', [PengajuanController::class, 'create'])->name('pengajuan.create');
Route::post('/layanan/{slug}/ajukan', [PengajuanController::class, 'store'])
    ->middleware('throttle:ajukan')->name('pengajuan.store');
Route::post('/layanan/{slug}/unggah', [UnggahController::class, 'store'])
    ->middleware('throttle:unggah')->name('pengajuan.unggah');

Route::get('/pengajuan/berhasil', [PengajuanController::class, 'berhasil'])->name('pengajuan.berhasil');
Route::get('/petugas/dokumen/{dokumen}', DokumenUnduhController::class)->name('petugas.dokumen.unduh');