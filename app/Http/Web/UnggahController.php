<?php

namespace App\Http\Controllers\Web;

use App\Exceptions\DokumenException;
use App\Http\Controllers\Controller;
use App\Models\JenisSurat;
use App\Services\DokumenService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;

class UnggahController extends Controller
{
    public function store(Request $request, string $slug, DokumenService $dokumen): JsonResponse
    {
        $jenis = JenisSurat::aktif()->where('slug', $slug)->firstOrFail();

        $data = $request->validate([
            'persyaratan_id' => ['required', 'integer'],
            'berkas' => ['required', 'file'],
        ], [
            'required' => ':attribute wajib diisi.',
            'integer' => ':attribute tidak valid.',
            'berkas.file' => 'Berkas tidak valid.',
            'berkas.uploaded' => 'Berkas gagal diunggah. Ukurannya mungkin melebihi batas server.',
        ], [
            'persyaratan_id' => 'Persyaratan',
            'berkas' => 'Berkas',
        ]);

        $persyaratan = $jenis->persyaratan()->whereKey($data['persyaratan_id'])->first();

        if ($persyaratan === null) {
            return response()->json(['message' => 'Persyaratan tidak dikenali.'], 422);
        }

        try {
            $hasil = $dokumen->simpanSementara($persyaratan, $request->file('berkas'));
        } catch (DokumenException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(Arr::only($hasil, ['token', 'nama_asli', 'ukuran', 'mime']));
    }
}