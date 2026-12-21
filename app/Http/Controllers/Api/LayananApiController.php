<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\JenisSurat;
use Illuminate\Http\JsonResponse;

class LayananApiController extends Controller
{
    public function index(): JsonResponse
    {
        $data = JenisSurat::aktif()->get()
            ->map(fn (JenisSurat $jenis) => $this->ringkas($jenis))
            ->values();

        return response()->json(['data' => $data]);
    }

    public function show(string $slug): JsonResponse
    {
        $jenis = JenisSurat::aktif()->where('slug', $slug)->firstOrFail();

        return response()->json([
            'data' => $this->ringkas($jenis) + [
                'field_tambahan' => $jenis->field_tambahan ?? [],
                'persyaratan' => $jenis->persyaratan->map(fn ($p) => [
                    'id' => $p->id,
                    'nama' => $p->nama,
                    'keterangan' => $p->keterangan,
                    'wajib' => $p->wajib,
                    'perlu_cek_ai' => $p->perlu_cek_ai,
                ])->values(),
            ],
        ]);
    }

    /** @return array<string, mixed> */
    private function ringkas(JenisSurat $jenis): array
    {
        return [
            'slug' => $jenis->slug,
            'nama' => $jenis->nama,
            'deskripsi' => $jenis->deskripsi,
            'estimasi_hari' => $jenis->estimasi_hari,
            'perlu_konfirmasi' => $jenis->perlu_konfirmasi,
        ];
    }
}