<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class PersyaratanSurat extends Model
{
    use SoftDeletes;

    protected $table = 'persyaratan_surat';

    protected $fillable = [
        'jenis_surat_id', 'nama', 'keterangan', 'wajib',
        'perlu_cek_ai', 'perlu_konfirmasi', 'urutan',
    ];

    protected function casts(): array
    {
        return [
            'wajib' => 'boolean',
            'perlu_cek_ai' => 'boolean',
            'perlu_konfirmasi' => 'boolean',
        ];
    }

    public function jenisSurat(): BelongsTo
    {
        return $this->belongsTo(JenisSurat::class, 'jenis_surat_id')->withTrashed();
    }

    public function dokumen(): HasMany
    {
        return $this->hasMany(DokumenPengajuan::class, 'persyaratan_id');
    }
}