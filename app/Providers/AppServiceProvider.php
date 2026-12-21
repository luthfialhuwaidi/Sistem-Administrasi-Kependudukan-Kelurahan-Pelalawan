<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // Unggah dokumen: cukup longgar untuk satu pengajuan dengan beberapa dokumen.
        RateLimiter::for('unggah', fn (Request $request) => Limit::perMinute(30)->by($request->ip()));

        // Pengiriman pengajuan: dibatasi ketat untuk mencegah spam.
        RateLimiter::for('ajukan', fn (Request $request) => [
            Limit::perMinute(5)->by($request->ip()),
            Limit::perHour(20)->by($request->ip()),
        ]);

        // Pelacakan: dibatasi per IP (pembatasan per nomor pengajuan ada di AksesService).
        RateLimiter::for('lacak', fn (Request $request) => Limit::perMinute(10)->by($request->ip()));
    }
}