<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\DokumenException;
use App\Exceptions\PengajuanException;
use App\Exceptions\StatusException;
use App\Http\Controllers\Controller;
use App\Http\Requests\SimpanPengajuanRequest;
use App\Services\PengajuanService;
use Illuminate\Http\JsonResponse;

class PengajuanApiController extends Controller
{
    public function store(SimpanPengajuanRequest $request, string $slug, PengajuanService $layanan): JsonResponse
    {
        try {
            $hasil = $layanan->buat(
                $request->jenis(),
                $request->dataPemohon(),
                $request->tokenDokumen(),
                $request->ip(),
            );
        } catch (PengajuanException | DokumenException | StatusException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        // Kode akses asli hanya dikirim SEKALI, di balasan ini.
        return response()
            ->json([
                'nomor_pengajuan' => $hasil['pengajuan']->nomor_pengajuan,
                'kode_akses' => $hasil['kode'],
                'status' => $hasil['pengajuan']->status->value,
            ], 201)
            ->header('Cache-Control', 'no-store, private');
    }
}