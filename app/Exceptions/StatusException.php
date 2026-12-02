<?php

namespace App\Exceptions;

use App\Enums\StatusPengajuan;
use DomainException;

final class StatusException extends DomainException
{
    public static function transisiTidakValid(StatusPengajuan $dari, StatusPengajuan $ke): self
    {
        return new self("Perpindahan status dari '{$dari->label()}' ke '{$ke->label()}' tidak diperbolehkan.");
    }

    public static function petugasDiperlukan(StatusPengajuan $ke): self
    {
        return new self("Perpindahan ke status '{$ke->label()}' harus dilakukan oleh petugas.");
    }

    public static function catatanWajib(StatusPengajuan $ke): self
    {
        return new self("Perpindahan ke status '{$ke->label()}' wajib disertai catatan atau alasan.");
    }

    public static function sudahAdaHistori(): self
    {
        return new self('Pengajuan ini sudah memiliki histori status.');
    }
}