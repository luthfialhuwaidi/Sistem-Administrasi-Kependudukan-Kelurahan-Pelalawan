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
}