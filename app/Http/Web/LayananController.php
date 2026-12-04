<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\JenisSurat;
use Illuminate\Contracts\View\View;

class LayananController extends Controller
{
    public function index(): View
    {
        return view('publik.layanan.index', [
            'layanan' => JenisSurat::aktif()->get(),
        ]);
    }

    public function show(string $slug): View
    {
        $jenis = JenisSurat::aktif()->where('slug', $slug)->firstOrFail();

        return view('publik.layanan.show', [
            'jenis' => $jenis,
            'persyaratan' => $jenis->persyaratan,
        ]);
    }
}