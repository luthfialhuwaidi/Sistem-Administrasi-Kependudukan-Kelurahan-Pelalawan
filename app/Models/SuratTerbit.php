<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SuratTerbit extends Model
{
    protected $table = 'surat_terbit';

    protected $fillable = [
        'pengajuan_id', 'nomor_surat', 'tanggal_terbit',
        'file_path', 'boleh_diunduh', 'diunggah_oleh',
    ];

    protected $hidden = ['file_path'];

    protected function casts(): array
    {
        return [
            'tanggal_terbit' => 'date',
            'boleh_diunduh' => 'boolean',
        ];
    }

    public function pengajuan(): BelongsTo
    {
        return $this->belongsTo(Pengajuan::class, 'pengajuan_id');
    }

    public function pengunggah(): BelongsTo
    {
        return $this->belongsTo(User::class, 'diunggah_oleh');
    }
}