<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\JenisSurat;
use App\Services\PengajuanService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class PengajuanController extends Controller
{
    public function create(string $slug): View
    {
        $jenis = JenisSurat::query()
            ->where('slug', $slug)
            ->where('aktif', true)
            ->firstOrFail();

        $persyaratan = $jenis->persyaratan()->get();

        $fieldTambahan = $jenis->field_tambahan ?? [];

        return view(
            'components.publik.pengajuan.form',
            compact('jenis', 'persyaratan', 'fieldTambahan')
        );
    }


    public function store(
        Request $request,
        string $slug,
        PengajuanService $pengajuanService
    ): RedirectResponse {
        $jenis = JenisSurat::query()
            ->where('slug', $slug)
            ->where('aktif', true)
            ->firstOrFail();

        // Normalisasi nomor HP.
        $noHp = $request->input('no_hp');

        if (is_string($noHp)) {
            $request->merge([
                'no_hp' => preg_replace('/[\s\-()]+/', '', $noHp),
            ]);
        }

        $aturan = [
            'nama_lengkap' => ['required', 'string', 'max:120'],
            'nik' => ['required', 'digits:16'],
            'no_kk' => ['required', 'digits:16'],
            'no_hp' => [
                'required',
                'string',
                'regex:/^(?:\+?62|0)[0-9]{8,13}$/',
            ],
            'alamat_ktp' => ['required', 'string', 'max:1000'],
            'alamat_domisili' => ['nullable', 'string', 'max:1000'],
            'tujuan' => ['required', 'string', 'max:200'],
            'keterangan' => ['nullable', 'string', 'max:2000'],
            'data_tambahan' => ['nullable', 'array'],
            'dokumen_token' => ['nullable', 'array'],
            'dokumen_token.*' => ['nullable', 'string'],
            'persetujuan' => ['accepted'],
        ];

        // Validasi field tambahan yang wajib.
        foreach ($jenis->field_tambahan ?? [] as $field) {
            if (! empty($field['key']) && ($field['wajib'] ?? false)) {
                $aturan['data_tambahan.' . $field['key']] = [
                    'required',
                    'string',
                    'max:2000',
                ];
            }
        }

        // Validasi dokumen persyaratan yang wajib.
        foreach ($jenis->persyaratan()->where('wajib', true)->get() as $persyaratan) {
            $aturan['dokumen_token.' . $persyaratan->id] = [
                'required',
                'string',
            ];
        }

        $data = $request->validate($aturan);

        $token = array_filter(
            $data['dokumen_token'] ?? [],
            fn($value) => is_string($value) && $value !== ''
        );

        unset($data['dokumen_token'], $data['persetujuan']);

        $hasil = $pengajuanService->buat(
            $jenis,
            $data,
            $token,
            $request->ip()
        );

        $request->session()->put('pengajuan_berhasil', [
            'id' => $hasil['pengajuan']->id,
            'nomor' => $hasil['pengajuan']->nomor_pengajuan,
            'kode' => $hasil['kode'],
            'dibuat_pada' => now()->timestamp,
        ]);

        return redirect()->route('pengajuan.berhasil');
    }

    public function berhasil(Request $request): View|RedirectResponse
    {
        $sesi = $request->session()->get('pengajuan_berhasil');

        if (! is_array($sesi)) {
            return redirect()->route('beranda');
        }

        if (
            ! isset($sesi['dibuat_pada'])
            || now()->timestamp - (int) $sesi['dibuat_pada'] > 600
        ) {
            $request->session()->forget('pengajuan_berhasil');

            return redirect()->route('beranda');
        }

        return view(
            'components.publik.pengajuan.berhasil',
            [
                'nomor' => $sesi['nomor'],
                'kode' => $sesi['kode'],
                'sesi' => $sesi,
            ]
        );
    }
}
