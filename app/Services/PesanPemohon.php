<?php

namespace App\Services;

use App\Enums\StatusPengajuan;
use App\Models\Pengajuan;

/**
 * Menyusun pesan untuk pemohon dan tautan WhatsApp-nya.
 * Pesan TIDAK PERNAH memuat kode akses, NIK, atau No. KK.
 */
class PesanPemohon
{
    /** Nomor WhatsApp berformat internasional tanpa plus (62812...), atau null jika tidak valid. */
    public function nomorWa(?string $hp): ?string
    {
        $angka = preg_replace('/\D/', '', (string) $hp) ?? '';

        if ($angka === '') {
            return null;
        }

        if (str_starts_with($angka, '0')) {
            $angka = '62' . substr($angka, 1);
        } elseif (str_starts_with($angka, '8')) {
            $angka = '62' . $angka;
        }

        return preg_match('/^62\d{8,13}$/', $angka) === 1 ? $angka : null;
    }

    public function urlLacak(): string
    {
        $dasar = (string) config('siap.pesan.url_publik');

        return $dasar !== '' ? rtrim($dasar, '/') . '/lacak' : route('lacak.form');
    }

    /** Teks pesan sesuai status; null jika status itu tidak perlu diberitahukan. */
    public function teks(Pengajuan $p): ?string
    {
        $p->loadMissing('jenisSurat', 'catatanPerbaikan', 'histori');

        $layanan = $p->jenisSurat?->nama ?? 'layanan';
        $pembuka = "Yth. {$p->nama_lengkap},\n\nPengajuan {$layanan} Anda (nomor {$p->nomor_pengajuan}) ";
        $penutup = "\n\n- Kelurahan Pelalawan";
        $url = $this->urlLacak();

        return match ($p->status) {
            StatusPengajuan::PerluPerbaikan => $pembuka . "memerlukan perbaikan.\n\nCatatan petugas:\n"
                . $this->catatanTerbuka($p)
                . "\n\nSilakan buka {$url}, masukkan nomor pengajuan dan kode akses Anda, lalu ganti dokumen yang diminta." . $penutup,
            StatusPengajuan::Disetujui => $pembuka . "telah disetujui dan sedang diproses penerbitannya.\n\nPantau perkembangannya di {$url}." . $penutup,
            StatusPengajuan::Selesai => $pembuka . 'telah selesai diproses. Silakan hubungi Kelurahan Pelalawan untuk pengambilan surat.' . $penutup,
            StatusPengajuan::Ditolak => $pembuka . "tidak dapat diproses.\n\nAlasan: " . $this->alasanDitolak($p)
                . "\n\nDetailnya dapat dilihat di {$url}." . $penutup,
            default => null,
        };
    }

    /** Tautan wa.me siap pakai; null jika nomor tidak valid atau tidak ada pesan untuk status ini. */
    public function tautanWa(Pengajuan $p): ?string
    {
        $nomor = $this->nomorWa($p->no_hp);
        $teks = $this->teks($p);

        if ($nomor === null || $teks === null) {
            return null;
        }

        return 'https://wa.me/' . $nomor . '?text=' . rawurlencode($teks);
    }

    private function catatanTerbuka(Pengajuan $p): string
    {
        $daftar = $p->catatanPerbaikan
            ->where('sudah_dipenuhi', false)
            ->map(fn ($c) => '- ' . $c->isi)
            ->implode("\n");

        return $daftar !== '' ? $daftar : '(lihat halaman pelacakan)';
    }

    private function alasanDitolak(Pengajuan $p): string
    {
        $catatan = $p->histori
            ->first(fn ($h) => $h->ke_status === StatusPengajuan::Ditolak)?->catatan;

        return $catatan ?: '(lihat halaman pelacakan)';
    }
}