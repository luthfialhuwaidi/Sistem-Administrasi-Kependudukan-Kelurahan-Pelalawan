<?php

namespace App\Exceptions;

use DomainException;

/** Pesan di sini aman ditampilkan ke pemohon. */
final class PengajuanException extends DomainException
{
    public static function layananNonaktif(): self
    {
        return new self('Layanan ini sedang tidak tersedia.');
    }

    public static function persyaratanTidakDikenal(): self
    {
        return new self('Dokumen yang dikirim tidak sesuai dengan layanan yang dipilih.');
    }

    /** @param  array<int, string>  $nama */
    public static function dokumenWajibBelumLengkap(array $nama): self
    {
        return new self('Dokumen wajib belum lengkap: ' . implode(', ', $nama) . '.');
    }

        public static function perbaikanKosong(): self
    {
        return new self('Pilih minimal satu dokumen pengganti.');
    }

    public static function tidakPerluPerbaikan(): self
    {
        return new self('Pengajuan ini tidak sedang meminta perbaikan.');
    }
}