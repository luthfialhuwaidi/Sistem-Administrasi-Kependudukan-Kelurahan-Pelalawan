<?php

namespace App\Http\Controllers\Web;

use App\Exceptions\DokumenException;
use App\Exceptions\PengajuanException;
use App\Exceptions\StatusException;
use App\Http\Controllers\Controller;
use App\Http\Requests\SimpanPengajuanRequest;
use App\Models\JenisSurat;
use App\Services\PengajuanService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Crypt;
use Throwable;

class PengajuanController extends Controller
{
    private const MENIT_KODE_TAMPIL = 10;

    public function __construct(private readonly PengajuanService $layanan)
    {
    }

    public function create(string $slug): View
    {
        $jenis = JenisSurat::aktif()->where('slug', $slug)->firstOrFail();

        return view('publik.pengajuan.form', [
            'jenis' => $jenis,
            'persyaratan' => $jenis->persyaratan,
            'fieldTambahan' => $jenis->field_tambahan ?? [],
        ]);
    }

    public function store(SimpanPengajuanRequest $request, string $slug): RedirectResponse
    {
        try {
            $hasil = $this->layanan->buat(
                $request->jenis(),
                $request->dataPemohon(),
                $request->tokenDokumen(),
                $request->ip(),
            );
        } catch (PengajuanException | DokumenException | StatusException $e) {
            return back()->withInput()->withErrors(['umum' => $e->getMessage()]);
        }

        // Kode asli hanya hidup sebentar di sesi (terenkripsi), lalu hilang.
        session()->put('hasil_pengajuan', Crypt::encryptString(json_encode([
            'nomor' => $hasil['pengajuan']->nomor_pengajuan,
            'kode' => $hasil['kode'],
            'sampai' => now()->addMinutes(self::MENIT_KODE_TAMPIL)->getTimestamp(),
        ], JSON_THROW_ON_ERROR)));

        return redirect()->route('pengajuan.berhasil');
    }

    public function berhasil(): View|Response|RedirectResponse
    {
        $data = null;
        $mentah = session('hasil_pengajuan');

        if (is_string($mentah)) {
            try {
                $data = json_decode(Crypt::decryptString($mentah), true, 512, JSON_THROW_ON_ERROR);
            } catch (Throwable) {
                $data = null;
            }
        }

        if (! is_array($data) || (int) ($data['sampai'] ?? 0) < now()->getTimestamp()) {
            session()->forget('hasil_pengajuan');

            return redirect()->route('beranda');
        }

        return response()
            ->view('publik.pengajuan.berhasil', [
                'nomor' => $data['nomor'],
                'kode' => $data['kode'],
                'menit' => self::MENIT_KODE_TAMPIL,
            ])
            ->header('Cache-Control', 'no-store, private');
    }
}