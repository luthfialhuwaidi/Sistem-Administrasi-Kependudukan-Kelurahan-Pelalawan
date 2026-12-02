<?php

namespace App\Services;

use App\Models\Pengajuan;
use Carbon\CarbonInterface;

final class HasilVerifikasi
{
    public const BERHASIL = 'berhasil';
    public const GAGAL = 'gagal';
    public const TERKUNCI = 'terkunci';

    private function __construct(
        public readonly string $hasil,
        public readonly ?Pengajuan $pengajuan = null,
        public readonly ?CarbonInterface $terkunciSampai = null,
    ) {
    }

    public static function berhasil(Pengajuan $pengajuan): self
    {
        return new self(self::BERHASIL, $pengajuan);
    }

    public static function gagal(): self
    {
        return new self(self::GAGAL);
    }

    public static function terkunci(CarbonInterface $sampai): self
    {
        return new self(self::TERKUNCI, null, $sampai);
    }

    public function isBerhasil(): bool
    {
        return $this->hasil === self::BERHASIL;
    }

    public function isTerkunci(): bool
    {
        return $this->hasil === self::TERKUNCI;
    }
}