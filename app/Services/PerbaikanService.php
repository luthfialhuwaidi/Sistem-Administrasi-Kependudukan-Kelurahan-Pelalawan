<?php

namespace App\Services;

use App\Enums\StatusPengajuan;
use App\Exceptions\PengajuanException;
use App\Models\Pengajuan;
use Illuminate\Support\Facades\DB;
use Throwable;

class PerbaikanService
{
    public function __construct(
        private readonly DokumenService $dokumen,
        private readonly StatusService $status,
    ) {
    }

    /**
     * Pemohon mengganti dokumen yang diminta, lalu status menjadi "diperbaiki".
     * Semua dalam satu transaksi; bila gagal, berkas baru yang sempat tertulis dibersihkan.
     *
     * @param  array<int|string, mixed>  $token  [persyaratan_id => token unggahan]
     */
    public function kirim(Pengajuan $pengajuan, array $token, ?string $ip = null): Pengajuan
    {
        $token = array_filter($token, fn ($t) => is_string($t) && $t !== '');

        if ($token === []) {
            throw PengajuanException::perbaikanKosong();
        }

        $pathBaru = [];

        try {
            DB::transaction(function () use ($pengajuan, $token, $ip, &$pathBaru): void {
                $terkini = Pengajuan::query()->lockForUpdate()->findOrFail($pengajuan->id);

                if ($terkini->status !== StatusPengajuan::PerluPerbaikan) {
                    throw PengajuanException::tidakPerluPerbaikan();
                }

                $persyaratan = $terkini->jenisSurat->persyaratan()->get()->keyBy('id');

                foreach (array_keys($token) as $id) {
                    if (! $persyaratan->has((int) $id)) {
                        throw PengajuanException::persyaratanTidakDikenal();
                    }
                }

                foreach ($token as $id => $t) {
                    $dokumen = $this->dokumen->lampirkan($terkini, $persyaratan->get((int) $id), $t, null, false);
                    $pathBaru[] = $dokumen->path;
                }

                $this->status->ubah($terkini, StatusPengajuan::Diperbaiki, null, 'Pemohon mengirim perbaikan dokumen.', $ip);
            });
        } catch (Throwable $e) {
            $this->dokumen->hapusBerkas($pathBaru);

            throw $e;
        }

        // Berhasil: file sementara tidak diperlukan lagi.
        foreach ($token as $t) {
            $this->dokumen->hapusSementara($t);
        }

        return $pengajuan->refresh();
    }
}