<?php

namespace App\Http\Controllers\Api;

use App\Enums\StatusPengajuan;
use App\Http\Controllers\Controller;
use App\Services\AksesService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LacakApiController extends Controller
{
    public function __invoke(Request $request, AksesService $akses): JsonResponse
    {
        $data = $request->validate([
            'nomor' => ['required', 'string', 'max:40'],
            'kode' => ['required', 'string', 'max:40'],
        ], [
            'required' => ':attribute wajib diisi.',
        ], [
            'nomor' => 'Nomor pengajuan',
            'kode' => 'Kode akses',
        ]);

        $hasil = $akses->verifikasi($data['nomor'], $data['kode'], $request->ip());

        if ($hasil->isTerkunci()) {
            return response()->json([
                'message' => 'Terlalu banyak percobaan. Silakan coba lagi nanti.',
                'terkunci_sampai' => $hasil->terkunciSampai?->toIso8601String(),
            ], 429);
        }

        if (! $hasil->isBerhasil()) {
            // Pesan sengaja sama untuk "nomor tidak ada" dan "kode salah".
            return response()->json(['message' => 'Nomor pengajuan atau kode akses tidak cocok.'], 401);
        }

        $p = $hasil->pengajuan->load(['jenisSurat', 'histori', 'catatanPerbaikan']);

        $alasanDitolak = $p->status === StatusPengajuan::Ditolak
            ? $p->histori->first(fn ($h) => $h->ke_status === StatusPengajuan::Ditolak)?->catatan
            : null;

        // Hanya data yang aman untuk pemohon: tanpa NIK, KK, hash, atau catatan internal.
        return response()
            ->json([
                'nomor_pengajuan' => $p->nomor_pengajuan,
                'layanan' => $p->jenisSurat?->nama,
                'status' => $p->status->value,
                'status_label' => $p->status->label(),
                'diajukan_at' => $p->diajukan_at?->toIso8601String(),
                'selesai_at' => $p->selesai_at?->toIso8601String(),
                'butuh_perbaikan' => $p->status === StatusPengajuan::PerluPerbaikan,
                'alasan_penolakan' => $alasanDitolak,
                'riwayat' => $p->histori->map(fn ($h) => [
                    'waktu' => $h->created_at?->toIso8601String(),
                    'status' => $h->ke_status->label(),
                ])->values(),
                'catatan_perbaikan' => $p->catatanPerbaikan->map(fn ($c) => [
                    'isi' => $c->isi,
                    'sudah_dipenuhi' => $c->sudah_dipenuhi,
                ])->values(),
            ])
            ->header('Cache-Control', 'no-store, private');
    }
}