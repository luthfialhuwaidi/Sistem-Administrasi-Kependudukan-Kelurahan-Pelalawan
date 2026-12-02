<?php

namespace App\Models;

use App\Enums\StatusPengajuan;
use App\Models\Concerns\TidakDapatDiubah;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HistoriStatus extends Model
{
    use TidakDapatDiubah;

    public const UPDATED_AT = null;

    protected $table = 'histori_status';

    protected $fillable = ['pengajuan_id', 'dari_status', 'ke_status', 'user_id', 'catatan'];

    protected function casts(): array
    {
        return [
            'dari_status' => StatusPengajuan::class,
            'ke_status' => StatusPengajuan::class,
            'created_at' => 'datetime',
        ];
    }

    public function pengajuan(): BelongsTo
    {
        return $this->belongsTo(Pengajuan::class, 'pengajuan_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}