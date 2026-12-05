<?php

namespace App\Policies;

use App\Models\Pengajuan;
use App\Models\User;

/**
 * Pengajuan hanya boleh DILIHAT oleh petugas aktif.
 * Tidak ada yang boleh membuat, mengubah, atau menghapus lewat panel:
 * pengajuan lahir dari form publik, dan status berubah lewat StatusService.
 * (Pembagian per role ditambahkan di tahap role/permission.)
 */
class PengajuanPolicy
{
    public function viewAny(User $user): bool
    {
        return (bool) $user->is_active;
    }

    public function view(User $user, Pengajuan $pengajuan): bool
    {
        return (bool) $user->is_active;
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, Pengajuan $pengajuan): bool
    {
        return false;
    }

    public function delete(User $user, Pengajuan $pengajuan): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }

    public function restore(User $user, Pengajuan $pengajuan): bool
    {
        return false;
    }

    public function forceDelete(User $user, Pengajuan $pengajuan): bool
    {
        return false;
    }
}