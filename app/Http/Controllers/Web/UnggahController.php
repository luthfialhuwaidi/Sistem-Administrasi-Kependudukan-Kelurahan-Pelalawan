<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\JenisSurat;
use App\Models\PersyaratanSurat;
use App\Services\DokumenService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

class UnggahController extends Controller
{
    public function store(
        Request $request,
        string $slug,
        DokumenService $dokumenService
    ): JsonResponse {
        $jenis = JenisSurat::query()
            ->where('slug', $slug)
            ->where('aktif', true)
            ->first();

        if (! $jenis) {
            return response()->json([
                'message' => 'Layanan tidak ditemukan atau tidak aktif.',
            ], 404);
        }

        $data = $request->validate([
            'persyaratan_id' => ['required', 'integer', 'min:1'],
            'berkas' => ['required', 'file'],
        ]);

        $persyaratan = PersyaratanSurat::query()
            ->where('id', $data['persyaratan_id'])
            ->where('jenis_surat_id', $jenis->id)
            ->first();

        if (! $persyaratan) {
            return response()->json([
                'message' => 'Persyaratan tidak sesuai dengan layanan yang dipilih.',
            ], 422);
        }

        try {
            $hasil = $dokumenService->simpanSementara(
                $persyaratan,
                $request->file('berkas')
            );

            return response()->json([
                'message' => 'Dokumen berhasil diunggah.',
                'token' => $hasil['token'],
                'nama_asli' => $hasil['nama_asli'],
                'mime' => $hasil['mime'],
                'ukuran' => $hasil['ukuran'],
            ]);
        } catch (Throwable $e) {
            report($e);

            return response()->json([
                'message' => 'Dokumen gagal diunggah. Periksa format dan ukuran berkas.',
            ], 422);
        }
    }
}
