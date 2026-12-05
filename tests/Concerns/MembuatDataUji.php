<?php

namespace Tests\Concerns;

use App\Enums\StatusPengajuan;
use App\Models\JenisSurat;
use App\Models\Pengajuan;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

trait MembuatDataUji
{
        protected function buatPetugas(): User
    {
        return User::factory()->create(['is_active' => true]);
    }

    /** Butuh JenisSuratSeeder sudah dijalankan. */
    protected function buatPengajuan(array $override = []): Pengajuan
    {
        $pengajuan = new Pengajuan();
        $pengajuan->forceFill(array_merge([
            'nomor_pengajuan' => 'SIAP-202612-' . strtoupper(Str::random(6)),
            'kode_akses_hash' => Hash::make('KODEUJI0000'),
            'jenis_surat_id' => JenisSurat::query()->orderBy('id')->firstOrFail()->id,
            'status' => StatusPengajuan::Diajukan,
            'nama_lengkap' => 'Warga Uji Coba',
            'nik' => '1471010101010001',   // data palsu
            'no_kk' => '1471010101010002', // data palsu
            'no_hp' => '081200000000',
            'alamat_ktp' => 'Jl. Contoh No. 1',
            'tujuan' => 'Uji coba',
            'persetujuan_data_at' => now(),
            'diajukan_at' => now(),
        ], $override))->save();

        return $pengajuan;
    }
}