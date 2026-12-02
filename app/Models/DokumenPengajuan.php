<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class DokumenPengajuan extends Model
{
    protected $table = 'dokumen_pengajuan';

    // 'aktif_key' adalah kolom generated database: jangan pernah diisi manual.
    protected $fillable = [
        'pengajuan_id', 'persyaratan_id', 'path', 'nama_asli',
        'mime', 'ukuran', 'hash_sha256', 'versi', 'aktif',
    ];

    // Path penyimpanan tidak pernah boleh ikut keluar di JSON/API.
    protected $hidden = ['path'];

    protected function casts(): array
    {
        return [
            'ukuran' => 'integer',
            'versi' => 'integer',
            'aktif' => 'boolean',
        ];
    }

    public function pengajuan(): BelongsTo
    {
        return $this->belongsTo(Pengajuan::class, 'pengajuan_id');
    }

    public function persyaratan(): BelongsTo
    {
        return $this->belongsTo(PersyaratanSurat::class, 'persyaratan_id')->withTrashed();
    }

    public function hasilAnalisis(): HasMany
    {
        return $this->hasMany(HasilAnalisisAi::class, 'dokumen_pengajuan_id');
    }

    public function hasilTerbaru(): HasOne
    {
        return $this->hasOne(HasilAnalisisAi::class, 'dokumen_pengajuan_id')->latestOfMany();
    }

    public function scopeAktif(Builder $query): Builder
    {
        return $query->where('aktif', true);
    }
}