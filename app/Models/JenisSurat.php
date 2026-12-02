<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class JenisSurat extends Model
{
    use SoftDeletes;

    protected $table = 'jenis_surat';

    protected $fillable = [
        'nama', 'slug', 'deskripsi', 'estimasi_hari', 'field_tambahan',
        'aktif', 'perlu_konfirmasi', 'urutan',
    ];

    protected function casts(): array
    {
        return [
            'field_tambahan' => 'array',
            'aktif' => 'boolean',
            'perlu_konfirmasi' => 'boolean',
        ];
    }

    public function persyaratan(): HasMany
    {
        return $this->hasMany(PersyaratanSurat::class, 'jenis_surat_id')->orderBy('urutan');
    }

    public function pengajuan(): HasMany
    {
        return $this->hasMany(Pengajuan::class, 'jenis_surat_id');
    }

    public function scopeAktif(Builder $query): Builder
    {
        return $query->where('aktif', true)->orderBy('urutan');
    }
}