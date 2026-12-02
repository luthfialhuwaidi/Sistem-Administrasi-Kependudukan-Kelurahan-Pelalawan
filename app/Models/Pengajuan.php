<?php

namespace App\Models;

use App\Enums\StatusPengajuan;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Pengajuan extends Model
{
    use SoftDeletes;

    protected $table = 'pengajuan';

    /**
     * Hanya data isian pemohon yang boleh mass-assignment.
     * Sengaja TIDAK termasuk: status, nomor_pengajuan, kode_akses_hash,
     * akses_gagal, terkunci_sampai, persetujuan_data_at, ditangani_oleh,
     * diajukan_at, selesai_at. Semuanya diisi oleh service (bukan input pengguna).
     */
    protected $fillable = [
        'jenis_surat_id', 'nama_lengkap', 'nik', 'no_kk', 'no_hp',
        'alamat_ktp', 'alamat_domisili', 'tujuan', 'keterangan', 'data_tambahan',
    ];

    protected $hidden = ['kode_akses_hash', 'nik', 'no_kk'];

    protected function casts(): array
    {
        return [
            'status' => StatusPengajuan::class,
            'nik' => 'encrypted',
            'no_kk' => 'encrypted',
            'data_tambahan' => 'array',
            'akses_gagal' => 'integer',
            'terkunci_sampai' => 'datetime',
            'persetujuan_data_at' => 'datetime',
            'diajukan_at' => 'datetime',
            'selesai_at' => 'datetime',
        ];
    }

    public function jenisSurat(): BelongsTo
    {
        return $this->belongsTo(JenisSurat::class, 'jenis_surat_id')->withTrashed();
    }

    public function petugas(): BelongsTo
    {
        return $this->belongsTo(User::class, 'ditangani_oleh');
    }

    public function dokumen(): HasMany
    {
        return $this->hasMany(DokumenPengajuan::class, 'pengajuan_id');
    }

    public function dokumenAktif(): HasMany
    {
        return $this->hasMany(DokumenPengajuan::class, 'pengajuan_id')->where('aktif', true);
    }

    public function histori(): HasMany
    {
        return $this->hasMany(HistoriStatus::class, 'pengajuan_id')->orderBy('created_at')->orderBy('id');
    }

    public function catatanPerbaikan(): HasMany
    {
        return $this->hasMany(CatatanPerbaikan::class, 'pengajuan_id');
    }

    public function suratTerbit(): HasOne
    {
        return $this->hasOne(SuratTerbit::class, 'pengajuan_id');
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class, 'pengajuan_id');
    }
}