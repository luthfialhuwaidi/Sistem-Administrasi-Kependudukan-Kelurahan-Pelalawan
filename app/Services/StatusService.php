<?php

namespace App\Services;

use App\Enums\StatusPengajuan;
use App\Exceptions\StatusException;
use App\Models\AuditLog;
use App\Models\CatatanPerbaikan;
use App\Models\HistoriStatus;
use App\Models\Pengajuan;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Satu-satunya tempat yang boleh mengubah status pengajuan.
 * Status, histori, dan audit selalu ditulis bersama dalam satu transaksi.
 *
 * Catatan: service ini memeriksa ATURAN TRANSISI. Pembatasan siapa (role) yang
 * boleh melakukan transisi tertentu dipasang di tahap Filament (policy/permission).
 */
class StatusService
{
    /** Mencatat histori awal (null -> diajukan) tepat setelah pengajuan dibuat. */
    public function catatPengajuanBaru(Pengajuan $pengajuan, ?string $ip = null): void
    {
        DB::transaction(function () use ($pengajuan, $ip): void {
            $terkini = Pengajuan::query()->lockForUpdate()->findOrFail($pengajuan->id);

            if (
                $terkini->status !== StatusPengajuan::Diajukan
                || HistoriStatus::where('pengajuan_id', $terkini->id)->exists()
            ) {
                throw StatusException::sudahAdaHistori();
            }

            HistoriStatus::create([
                'pengajuan_id' => $terkini->id,
                'dari_status' => null,
                'ke_status' => StatusPengajuan::Diajukan,
                'user_id' => null,
                'catatan' => 'Pengajuan diterima sistem.',
            ]);

            $this->catatAudit('pengajuan.dibuat', $terkini, null, ['status' => StatusPengajuan::Diajukan->value], $ip);
        });
    }

    public function ubah(
        Pengajuan $pengajuan,
        StatusPengajuan $tujuan,
        ?User $petugas = null,
        ?string $catatan = null,
        ?string $ip = null,
    ): Pengajuan {
        $catatan = $catatan !== null ? trim($catatan) : null;
        $catatan = ($catatan === '') ? null : $catatan;

        DB::transaction(function () use ($pengajuan, $tujuan, $petugas, $catatan, $ip): void {
            // Baca ulang dengan kunci baris: status di memori bisa sudah basi
            // (misalnya petugas lain baru saja mengubahnya).
            $terkini = Pengajuan::query()->lockForUpdate()->findOrFail($pengajuan->id);
            $dari = $terkini->status;

            if (! $dari->bolehKe($tujuan)) {
                throw StatusException::transisiTidakValid($dari, $tujuan);
            }

            // Hanya "Diperbaiki" yang boleh dilakukan pemohon (tanpa petugas).
            if ($petugas === null && $tujuan !== StatusPengajuan::Diperbaiki) {
                throw StatusException::petugasDiperlukan($tujuan);
            }

            if ($tujuan->memerlukanCatatan() && $catatan === null) {
                throw StatusException::catatanWajib($tujuan);
            }

            $terkini->status = $tujuan;

            if ($tujuan === StatusPengajuan::DalamPemeriksaan && $petugas !== null) {
                $terkini->ditangani_oleh = $petugas->id;
            }

            // selesai_at = waktu proses berakhir (selesai ATAU ditolak)
            if ($tujuan->isFinal()) {
                $terkini->selesai_at = now();
            }

            $terkini->save();

            HistoriStatus::create([
                'pengajuan_id' => $terkini->id,
                'dari_status' => $dari,
                'ke_status' => $tujuan,
                'user_id' => $petugas?->id,
                'catatan' => $catatan,
            ]);

            // Catatan untuk pemohon: dibuat saat diminta perbaikan, ditandai terpenuhi saat diperbaiki.
            if ($tujuan === StatusPengajuan::PerluPerbaikan && $petugas !== null) {
                CatatanPerbaikan::create([
                    'pengajuan_id' => $terkini->id,
                    'user_id' => $petugas->id,
                    'isi' => $catatan,
                ]);
            }

            if ($tujuan === StatusPengajuan::Diperbaiki) {
                CatatanPerbaikan::query()
                    ->where('pengajuan_id', $terkini->id)
                    ->where('sudah_dipenuhi', false)
                    ->update(['sudah_dipenuhi' => true, 'dipenuhi_at' => now()]);
            }

            $this->catatAudit('status.ubah', $terkini, $petugas, [
                'dari' => $dari->value,
                'ke' => $tujuan->value,
            ], $ip);
        });

        return $pengajuan->refresh();
    }

    private function catatAudit(string $aksi, Pengajuan $pengajuan, ?User $petugas, array $meta, ?string $ip): void
    {
        AuditLog::create([
            'user_id' => $petugas?->id,
            'aksi' => $aksi,
            'pengajuan_id' => $pengajuan->id,
            'nomor_pengajuan' => $pengajuan->nomor_pengajuan,
            'meta' => $meta,
            'ip_address' => $ip,
        ]);
    }
}