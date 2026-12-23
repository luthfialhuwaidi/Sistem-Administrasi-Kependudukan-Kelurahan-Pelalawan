<?php

namespace App\Http\Controllers\Petugas;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Pengajuan;
use App\Services\PesanPemohon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class PesanWaController extends Controller
{
    public function __invoke(Request $request, Pengajuan $pengajuan, PesanPemohon $pesan): RedirectResponse
    {
        $user = $request->user();

        abort_unless($user !== null && $user->is_active, 403);
        abort_unless($user->can('view', $pengajuan), 403);

        // null = status ini tidak punya pesan, atau nomor HP pemohon tidak valid
        $tautan = $pesan->tautanWa($pengajuan);
        abort_if($tautan === null, 404);

        AuditLog::create([
            'user_id' => $user->id,
            'aksi' => 'pesan.wa_disiapkan',
            'pengajuan_id' => $pengajuan->id,
            'nomor_pengajuan' => $pengajuan->nomor_pengajuan,
            'meta' => ['status' => $pengajuan->status->value],
            'ip_address' => $request->ip(),
        ]);

        return redirect()->away($tautan);
    }
}