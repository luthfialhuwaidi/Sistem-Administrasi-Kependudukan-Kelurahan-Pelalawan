<?php

namespace App\Services;

use App\Enums\StatusPengajuan;
use App\Exceptions\PengajuanException;
use App\Models\JenisSurat;
use App\Models\Pengajuan;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Throwable;

class PengajuanService
{
    public function __construct(
        private readonly AksesService $akses,
        private readonly StatusService $status,
        private readonly DokumenService $dokumen,
    ) {
    }

    /**
     * Membuat pengajuan lengkap dalam SATU transaksi: data pemohon, semua dokumen,
     * dan histori awal. Gagal di mana pun = tidak ada yang tersimpan.
     *
     * @param  array<string, mixed>  $data   nama_lengkap, nik, no_kk, no_hp, alamat_ktp,
     *                                       alamat_domisili?, tujuan, keterangan?, data_tambahan?
     * @param  array<int, string>  $token    [persyaratan_id => token unggahan sementara]
     * @return array{pengajuan: Pengajuan, kode: string}  kode asli HANYA dikembalikan di sini
     */
    public function buat(JenisSurat $jenis, array $data, array $token, ?string $ip = null): array
    {
        if (! $jenis->aktif) {
            throw PengajuanException::layananNonaktif();
        }

        $persyaratan = $jenis->persyaratan()->get()->keyBy('id');

        foreach (array_keys($token) as $id) {
            if (! $persyaratan->has((int) $id)) {
                throw PengajuanException::persyaratanTidakDikenal();
            }
        }

        $kurang = $persyaratan
            ->filter(fn ($p) => $p->wajib && empty($token[$p->id]))
            ->pluck('nama')
            ->values()
            ->all();

        if ($kurang !== []) {
            throw PengajuanException::dokumenWajibBelumLengkap($kurang);
        }

        $kredensial = $this->akses->buatKredensial();
        $pengajuanId = null;

        try {
            $pengajuan = DB::transaction(function () use ($jenis, $data, $token, $persyaratan, $kredensial, $ip, &$pengajuanId): Pengajuan {
                $p = new Pengajuan();
                $p->fill(Arr::only($data, [
                    'nama_lengkap', 'nik', 'no_kk', 'no_hp', 'alamat_ktp',
                    'alamat_domisili', 'tujuan', 'keterangan', 'data_tambahan',
                ]));
                $p->forceFill([
                    'jenis_surat_id' => $jenis->id,
                    'nomor_pengajuan' => $kredensial['nomor'],
                    'kode_akses_hash' => $kredensial['hash'],
                    'status' => StatusPengajuan::Diajukan,
                    'persetujuan_data_at' => now(),
                    'diajukan_at' => now(),
                ])->save();

                $pengajuanId = $p->id;

                foreach ($token as $id => $t) {
                    $this->dokumen->lampirkan($p, $persyaratan->get((int) $id), $t, null, false);
                }

                $this->status->catatPengajuanBaru($p, $ip);

                return $p;
            });
        } catch (Throwable $e) {
            // Database sudah dibatalkan; bersihkan salinan berkas yang sempat tertulis.
            if ($pengajuanId !== null) {
                $this->dokumen->hapusBerkasPengajuan($pengajuanId);
            }

            throw $e;
        }

        // Berhasil: file sementara tidak diperlukan lagi.
        foreach ($token as $t) {
            $this->dokumen->hapusSementara($t);
        }

        return ['pengajuan' => $pengajuan, 'kode' => $kredensial['kode']];
    }
}