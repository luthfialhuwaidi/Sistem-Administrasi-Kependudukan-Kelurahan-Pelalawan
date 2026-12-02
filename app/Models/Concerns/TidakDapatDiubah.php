<?php

namespace App\Models\Concerns;

use LogicException;

/**
 * Model append-only: boleh dibuat, tidak boleh diubah atau dihapus lewat Eloquent.
 * Catatan: ini tidak menghentikan query mentah / akses langsung ke database.
 */
trait TidakDapatDiubah
{
    public static function bootTidakDapatDiubah(): void
    {
        static::updating(function ($model): void {
            throw new LogicException(class_basename($model) . ' bersifat append-only dan tidak dapat diubah.');
        });

        static::deleting(function ($model): void {
            throw new LogicException(class_basename($model) . ' bersifat append-only dan tidak dapat dihapus.');
        });
    }
}