<?php

namespace App\Http\Controllers\Petugas;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\DokumenPengajuan;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class DokumenUnduhController extends Controller
{
    public function __invoke(Request $request, DokumenPengajuan $dokumen): Response
    {
        $user = $request->user();

        abort_unless($user !== null && $user->is_active, 403);

        // null jika pengajuannya sudah dihapus (soft delete)
        $pengajuan = $dokumen->pengajuan;
        abort_if($pengajuan === null, 404);
        abort_unless($user->can('view', $pengajuan), 403);

        $disk = Storage::disk((string) config('siap.dokumen.disk'));
        abort_unless($disk->exists($dokumen->path), 404);

        AuditLog::create([
            'user_id' => $user->id,
            'aksi' => 'dokumen.dilihat',
            'pengajuan_id' => $pengajuan->id,
            'nomor_pengajuan' => $pengajuan->nomor_pengajuan,
            'meta' => ['dokumen_id' => $dokumen->id, 'versi' => $dokumen->versi],
            'ip_address' => $request->ip(),
        ]);

        // Nama unduhan dibuat sendiri; nama asli dari pemohon tidak pernah dipakai di header.
        $ekstensi = config('siap.dokumen.tipe_diizinkan')[$dokumen->mime] ?? 'bin';
        $nama = Str::slug(
            $pengajuan->nomor_pengajuan . ' ' . ($dokumen->persyaratan?->nama ?? 'dokumen') . ' v' . $dokumen->versi
        ) . '.' . $ekstensi;

        return $disk->response($dokumen->path, $nama, [
            'Content-Type' => $dokumen->mime,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}