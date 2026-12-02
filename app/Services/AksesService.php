<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Pengajuan;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class AksesService
{
    /**
     * Kredensial baru untuk pengajuan. Kode asli HANYA ada di sini (ditampilkan
     * sekali ke pemohon); yang disimpan ke database hanya hash-nya.
     *
     * @return array{nomor: string, kode: string, hash: string}
     */
    public function buatKredensial(): array
    {
        $kode = $this->buatKodeAkses();

        return [
            'nomor' => $this->buatNomorPengajuan(),
            'kode' => $kode,
            'hash' => Hash::make($this->normalisasi($kode)),
        ];
    }

    public function buatNomorPengajuan(): string
    {
        do {
            $nomor = sprintf(
                '%s-%s-%s',
                config('siap.akses.prefix_nomor'),
                now()->format('Ym'),
                $this->acak(6)
            );
        } while (Pengajuan::withTrashed()->where('nomor_pengajuan', $nomor)->exists());

        return $nomor;
    }

    public function buatKodeAkses(): string
    {
        $mentah = $this->acak((int) config('siap.akses.panjang_kode'));

        return implode('-', str_split($mentah, 4));
    }

    /** Huruf kecil, spasi, dan tanda hubung diabaikan saat pemohon mengetik kode. */
    public function normalisasi(string $kode): string
    {
        return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $kode) ?? '');
    }

    /**
     * Memeriksa nomor + kode untuk halaman tracking.
     * Dikunci per pengajuan: setelah N kali salah, akses diblokir sementara.
     */
    public function verifikasi(string $nomor, string $kode, ?string $ip = null): HasilVerifikasi
    {
        $nomor = strtoupper(trim($nomor));
        $kode = $this->normalisasi($kode);

        return DB::transaction(function () use ($nomor, $kode, $ip): HasilVerifikasi {
            $pengajuan = Pengajuan::query()
                ->where('nomor_pengajuan', $nomor)
                ->lockForUpdate()
                ->first();

            if ($pengajuan === null) {
                // Samakan waktu respons agar nomor yang tidak ada tidak mudah dibedakan.
                Hash::check($kode, $this->hashPalsu());

                return HasilVerifikasi::gagal();
            }

            // Selama terkunci, kode tidak diperiksa sama sekali.
            if ($pengajuan->terkunci_sampai !== null && $pengajuan->terkunci_sampai->isFuture()) {
                return HasilVerifikasi::terkunci($pengajuan->terkunci_sampai);
            }

            if (Hash::check($kode, $pengajuan->kode_akses_hash)) {
                if ($pengajuan->akses_gagal > 0 || $pengajuan->terkunci_sampai !== null) {
                    $pengajuan->akses_gagal = 0;
                    $pengajuan->terkunci_sampai = null;
                    $pengajuan->save();
                }

                return HasilVerifikasi::berhasil($pengajuan);
            }

            return $this->catatGagal($pengajuan, $ip);
        });
    }

    /**
     * Petugas menerbitkan kode baru (misalnya kode hilang). Kode lama langsung tidak berlaku.
     * Mengembalikan kode asli untuk disampaikan ke pemohon.
     */
    public function terbitkanUlang(Pengajuan $pengajuan, User $petugas, ?string $ip = null): string
    {
        $kode = $this->buatKodeAkses();

        DB::transaction(function () use ($pengajuan, $petugas, $kode, $ip): void {
            $terkini = Pengajuan::query()->lockForUpdate()->findOrFail($pengajuan->id);

            $terkini->kode_akses_hash = Hash::make($this->normalisasi($kode));
            $terkini->akses_gagal = 0;
            $terkini->terkunci_sampai = null;
            $terkini->save();

            AuditLog::create([
                'user_id' => $petugas->id,
                'aksi' => 'akses.kode_diterbitkan_ulang',
                'pengajuan_id' => $terkini->id,
                'nomor_pengajuan' => $terkini->nomor_pengajuan,
                'ip_address' => $ip,
            ]);
        });

        return $kode;
    }

    private function catatGagal(Pengajuan $pengajuan, ?string $ip): HasilVerifikasi
    {
        $pengajuan->akses_gagal = $pengajuan->akses_gagal + 1;

        if ($pengajuan->akses_gagal >= (int) config('siap.akses.maks_gagal')) {
            $sampai = now()->addMinutes((int) config('siap.akses.durasi_kunci_menit'));

            $pengajuan->akses_gagal = 0;
            $pengajuan->terkunci_sampai = $sampai;
            $pengajuan->save();

            AuditLog::create([
                'user_id' => null,
                'aksi' => 'akses.terkunci',
                'pengajuan_id' => $pengajuan->id,
                'nomor_pengajuan' => $pengajuan->nomor_pengajuan,
                'meta' => ['terkunci_sampai' => $sampai->toIso8601String()],
                'ip_address' => $ip,
            ]);

            return HasilVerifikasi::terkunci($sampai);
        }

        $pengajuan->save();

        return HasilVerifikasi::gagal();
    }

    private function hashPalsu(): string
    {
        static $hash = null;

        return $hash ??= Hash::make(Str::random(32));
    }

    private function acak(int $panjang): string
    {
        $alfabet = (string) config('siap.akses.alfabet');
        $maks = strlen($alfabet) - 1;
        $hasil = '';

        for ($i = 0; $i < $panjang; $i++) {
            $hasil .= $alfabet[random_int(0, $maks)];
        }

        return $hasil;
    }
}