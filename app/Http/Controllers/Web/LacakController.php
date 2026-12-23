<?php

namespace App\Http\Controllers\Web;

use App\Exceptions\DokumenException;
use App\Exceptions\PengajuanException;
use App\Exceptions\StatusException;
use App\Http\Controllers\Controller;
use App\Models\Pengajuan;
use App\Services\AksesService;
use App\Services\PerbaikanService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Crypt;
use Throwable;

class LacakController extends Controller
{
    private const MENIT_SESI = 30;

    public function __construct(
        private readonly AksesService $akses,
        private readonly PerbaikanService $perbaikan,
    ) {
    }

    public function form(): View
    {
        return view('publik.lacak.form');
    }

    public function cek(Request $request): RedirectResponse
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

        $hasil = $this->akses->verifikasi($data['nomor'], $data['kode'], $request->ip());

        if ($hasil->isTerkunci()) {
            return back()->withInput($request->only('nomor'))->withErrors([
                'umum' => 'Terlalu banyak percobaan. Silakan coba lagi pukul ' . $hasil->terkunciSampai->format('H:i') . '.',
            ]);
        }

        if (! $hasil->isBerhasil()) {
            // Pesan sengaja sama untuk "nomor tidak ada" dan "kode salah".
            return back()->withInput($request->only('nomor'))->withErrors([
                'umum' => 'Nomor pengajuan atau kode akses tidak cocok.',
            ]);
        }

        $request->session()->regenerate();
        $request->session()->put('akses_lacak', Crypt::encryptString(json_encode([
            'id' => $hasil->pengajuan->id,
            'sampai' => now()->addMinutes(self::MENIT_SESI)->getTimestamp(),
        ], JSON_THROW_ON_ERROR)));

        return redirect()->route('lacak.hasil');
    }

    public function hasil(Request $request): Response|RedirectResponse
    {
        $pengajuan = $this->pengajuanDariSesi($request);

        if ($pengajuan === null) {
            return redirect()->route('lacak.form');
        }

        $pengajuan->load([
            'jenisSurat.persyaratan',
            'histori',
            'catatanPerbaikan',
            'dokumenAktif.persyaratan',
            'dokumenAktif.hasilTerbaru',
        ]);

        return response()
            ->view('publik.lacak.hasil', ['p' => $pengajuan])
            ->header('Cache-Control', 'no-store, private');
    }

    public function perbaiki(Request $request): RedirectResponse
    {
        $pengajuan = $this->pengajuanDariSesi($request);

        if ($pengajuan === null) {
            return redirect()->route('lacak.form');
        }

        $data = $request->validate([
            'dokumen_token' => ['required', 'array', 'min:1'],
            'dokumen_token.*' => ['nullable', 'string', 'max:8000'],
        ], [
            'dokumen_token.required' => 'Pilih minimal satu dokumen pengganti.',
        ]);

        try {
            $this->perbaikan->kirim($pengajuan, $data['dokumen_token'], $request->ip());
        } catch (PengajuanException | DokumenException | StatusException $e) {
            return back()->withErrors(['umum' => $e->getMessage()]);
        }

        return redirect()->route('lacak.hasil')
            ->with('sukses', 'Perbaikan Anda sudah dikirim dan menunggu diperiksa petugas.');
    }

    public function keluar(Request $request): RedirectResponse
    {
        $request->session()->forget('akses_lacak');

        return redirect()->route('lacak.form');
    }

    private function pengajuanDariSesi(Request $request): ?Pengajuan
    {
        $mentah = $request->session()->get('akses_lacak');

        if (is_string($mentah)) {
            try {
                $data = json_decode(Crypt::decryptString($mentah), true, 512, JSON_THROW_ON_ERROR);
            } catch (Throwable) {
                $data = null;
            }

            if (is_array($data) && (int) ($data['sampai'] ?? 0) >= now()->getTimestamp()) {
                $pengajuan = Pengajuan::query()->find((int) ($data['id'] ?? 0));

                if ($pengajuan !== null) {
                    return $pengajuan;
                }
            }
        }

        $request->session()->forget('akses_lacak');

        return null;
    }
}