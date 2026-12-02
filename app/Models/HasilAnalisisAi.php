<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Hasil pemeriksaan KUALITAS GAMBAR oleh CNN (rekomendasi awal).
 * BUKAN verifikasi keaslian atau kebenaran dokumen.
 */
class HasilAnalisisAi extends Model
{
    protected $table = 'hasil_analisis_ai';

    protected $fillable = [
        'dokumen_pengajuan_id', 'status_proses', 'label', 'confidence',
        'probabilitas', 'model_version', 'inference_ms', 'rekomendasi',
    ];

    protected function casts(): array
    {
        return [
            'confidence' => 'decimal:4',
            'probabilitas' => 'array',
            'inference_ms' => 'integer',
        ];
    }

    public function dokumen(): BelongsTo
    {
        return $this->belongsTo(DokumenPengajuan::class, 'dokumen_pengajuan_id');
    }
}