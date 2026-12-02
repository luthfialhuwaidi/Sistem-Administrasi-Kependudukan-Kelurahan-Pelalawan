<?php

namespace App\Exceptions;

use App\Enums\StatusPengajuan;
use DomainException;

/** Pesan di sini aman ditampilkan ke pemohon (tidak membocorkan detail internal). */
final class DokumenException extends DomainException
{
    public static function uploadGagal(): self
    {
        return new self('Unggahan gagal. Silakan coba lagi.');
    }

    public static function terlaluBesar(int $maksKb): self
    {
        $mb = round($maksKb / 1024, 1);

        return new self("Ukuran berkas melebihi batas {$mb} MB.");
    }

    public static function tipeTidakDiizinkan(): self
    {
        return new self('Jenis berkas tidak diizinkan. Gunakan JPG, PNG, atau PDF.');
    }

    public static function berkasTidakValid(): self
    {
        return new self('Isi berkas tidak valid atau rusak. Silakan unggah ulang.');
    }

    public static function tokenTidakValid(): self
    {
        return new self('Unggahan tidak dikenali. Silakan unggah ulang dokumen.');
    }

    public static function tokenKedaluwarsa(): self
    {
        return new self('Unggahan sudah kedaluwarsa. Silakan unggah ulang dokumen.');
    }

    public static function persyaratanTidakSesuai(): self
    {
        return new self('Persyaratan tidak sesuai dengan jenis surat yang diajukan.');
    }

    public static function statusTidakMengizinkan(StatusPengajuan $status): self
    {
        return new self("Dokumen tidak dapat diubah pada status '{$status->label()}'.");
    }
}