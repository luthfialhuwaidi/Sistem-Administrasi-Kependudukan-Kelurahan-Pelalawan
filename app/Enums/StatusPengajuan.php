<?php

namespace App\Enums;

enum StatusPengajuan: string
{
    case Diajukan = 'diajukan';
    case DalamPemeriksaan = 'dalam_pemeriksaan';
    case PerluPerbaikan = 'perlu_perbaikan';
    case Diperbaiki = 'diperbaiki';
    case Disetujui = 'disetujui';
    case Selesai = 'selesai';
    case Ditolak = 'ditolak';

        /** Mengubah nilai apa pun (enum atau string) menjadi enum; null jika tidak dikenal. */
    public static function dari(mixed $nilai): ?self
    {
        if ($nilai instanceof self) {
            return $nilai;
        }

        return is_string($nilai) ? self::tryFrom($nilai) : null;
    }

    /** @return array<string, string> [nilai => label], untuk filter dan pilihan */
    public static function opsi(): array
    {
        $hasil = [];

        foreach (self::cases() as $status) {
            $hasil[$status->value] = $status->label();
        }

        return $hasil;
    }

    public function label(): string
    {
        return match ($this) {
            self::Diajukan => 'Diajukan',
            self::DalamPemeriksaan => 'Dalam Pemeriksaan',
            self::PerluPerbaikan => 'Perlu Perbaikan',
            self::Diperbaiki => 'Sudah Diperbaiki',
            self::Disetujui => 'Disetujui',
            self::Selesai => 'Selesai',
            self::Ditolak => 'Ditolak',
        };
    }

    /** Nama warna gaya Filament (dipakai badge di tahap Filament). */
    public function warna(): string
    {
        return match ($this) {
            self::Diajukan => 'gray',
            self::DalamPemeriksaan => 'info',
            self::PerluPerbaikan => 'warning',
            self::Diperbaiki => 'primary',
            self::Disetujui, self::Selesai => 'success',
            self::Ditolak => 'danger',
        };
    }

    /**
     * Satu-satunya sumber kebenaran untuk transisi status yang sah.
     *
     * @return array<int, self>
     */
    public function transisiTujuan(): array
    {
        return match ($this) {
            self::Diajukan => [self::DalamPemeriksaan],
            self::DalamPemeriksaan => [self::PerluPerbaikan, self::Disetujui, self::Ditolak],
            self::PerluPerbaikan => [self::Diperbaiki],
            self::Diperbaiki => [self::DalamPemeriksaan],
            self::Disetujui => [self::Selesai],
            self::Selesai, self::Ditolak => [],
        };
    }

    public function bolehKe(self $tujuan): bool
    {
        return in_array($tujuan, $this->transisiTujuan(), true);
    }

    /** Status akhir: tidak ada transisi keluar. */
    public function isFinal(): bool
    {
        return $this->transisiTujuan() === [];
    }

    /** Perpindahan KE status ini wajib disertai catatan/alasan. */
    public function memerlukanCatatan(): bool
    {
        return in_array($this, [self::PerluPerbaikan, self::Ditolak], true);
    }
        /** Keterangan singkat untuk pemohon di halaman pelacakan. */
    public function keteranganPemohon(): string
    {
        return match ($this) {
            self::Diajukan => 'Pengajuan Anda sudah kami terima dan menunggu diperiksa petugas.',
            self::DalamPemeriksaan => 'Petugas sedang memeriksa pengajuan dan dokumen Anda.',
            self::PerluPerbaikan => 'Ada hal yang perlu Anda perbaiki. Baca catatan petugas di bawah, lalu ganti dokumen yang diminta.',
            self::Diperbaiki => 'Perbaikan Anda sudah kami terima dan menunggu diperiksa ulang.',
            self::Disetujui => 'Pengajuan Anda disetujui dan surat sedang diproses sesuai prosedur kelurahan.',
            self::Selesai => 'Proses pengajuan Anda telah selesai. Silakan hubungi Kelurahan Pelalawan untuk pengambilan surat.',
            self::Ditolak => 'Pengajuan Anda tidak dapat diproses. Lihat alasannya di bawah.',
        };
    }
}