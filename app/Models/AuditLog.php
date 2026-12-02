<?php

namespace App\Models;

use App\Models\Concerns\TidakDapatDiubah;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AuditLog extends Model
{
    use TidakDapatDiubah;

    public const UPDATED_AT = null;

    protected $fillable = ['user_id', 'aksi', 'pengajuan_id', 'nomor_pengajuan', 'meta', 'ip_address'];

    protected function casts(): array
    {
        return [
            'meta' => 'array',
            'created_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function pengajuan(): BelongsTo
    {
        return $this->belongsTo(Pengajuan::class, 'pengajuan_id')->withTrashed();
    }
}