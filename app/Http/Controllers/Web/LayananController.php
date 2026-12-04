<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\JenisSurat;
use Illuminate\Contracts\View\View;

class LayananController extends Controller
{
    public function index(): View
    {
        $layanan = JenisSurat::query()
            ->aktif()
            ->get();

        return view(
            'components.publik.layanan.index',
            compact('layanan')
        );
    }

    public function show(string $slug): View
    {
        $jenis = JenisSurat::query()
            ->where('slug', $slug)
            ->where('aktif', true)
            ->firstOrFail();

        $persyaratan = $jenis->persyaratan()
            ->orderBy('urutan')
            ->get();

        return view(
            'components.publik.layanan.show',
            compact('jenis', 'persyaratan')
        );
    }
}
