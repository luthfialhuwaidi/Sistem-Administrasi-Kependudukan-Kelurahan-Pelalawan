<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CatatanPerbaikan extends Model
{
    protected $table = 'catatan_perbaikan';

    protected $fillable = [
        'pengajuan_id', 'user_id', 'persyaratan_id', 'isi',
        'sudah_dipenuhi', 'dipenuhi_at',
    ];

    protected function casts(): array
    {
        return [
            'sudah_dipenuhi' => 'boolean',
            'dipenuhi_at' => 'datetime',
        ];
    }

    public function pengajuan(): BelongsTo
    {
        return $this->belongsTo(Pengajuan::class, 'pengajuan_id');
    }

    public function petugas(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function persyaratan(): BelongsTo
    {
        return $this->belongsTo(PersyaratanSurat::class, 'persyaratan_id')->withTrashed();
    }
}