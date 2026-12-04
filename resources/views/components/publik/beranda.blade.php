@extends('layouts.publik')

@section('judul', 'Beranda')

@section('isi')
<section class="hero py-5">
    <div class="container py-4">
        <div class="row">
            <div class="col-lg-8">
                <h1 class="display-5 fw-bold">Ajukan surat kelurahan secara online</h1>
                <p class="lead mb-4">
                    Isi data, unggah dokumen persyaratan, dan pantau prosesnya dari mana saja.
                    Layanan Kelurahan Pelalawan untuk warga yang sibuk atau tinggal di luar daerah.
                </p>
                <a href="{{ route('layanan.index') }}" class="btn btn-siap btn-lg">Lihat Layanan</a>
            </div>
        </div>
    </div>
</section>

<section class="container py-5">
    <h2 class="h4 fw-bold text-siap mb-4">Bagaimana caranya?</h2>
    <div class="row g-4">
        @foreach ([
            ['Pilih layanan', 'Pilih jenis surat dan baca persyaratannya.'],
            ['Isi data dan unggah dokumen', 'Lengkapi formulir dan foto/scan dokumen persyaratan.'],
            ['Simpan nomor dan kode akses', 'Kode ini dipakai untuk memantau pengajuan Anda.'],
            ['Petugas memproses', 'Petugas kelurahan memeriksa berkas. Penerbitan surat mengikuti prosedur resmi.'],
        ] as $i => [$judul, $isi])
            <div class="col-md-6 col-lg-3">
                <div class="d-flex gap-3">
                    <span class="langkah-nomor flex-shrink-0">{{ $i + 1 }}</span>
                    <div>
                        <div class="fw-semibold">{{ $judul }}</div>
                        <div class="small text-secondary">{{ $isi }}</div>
                    </div>
                </div>
            </div>
        @endforeach
    </div>
</section>

<section class="container pb-4">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h2 class="h4 fw-bold text-siap mb-0">Layanan</h2>
        <a href="{{ route('layanan.index') }}" class="small">Semua layanan</a>
    </div>

    @if ($layanan->isEmpty())
        <div class="alert alert-secondary">Belum ada layanan yang tersedia.</div>
    @else
        <div class="row g-3">
            @foreach ($layanan as $item)
                <div class="col-md-6 col-lg-4">
                    <a href="{{ route('layanan.show', $item->slug) }}" class="text-decoration-none">
                        <div class="card h-100 border-0 shadow-sm kartu-layanan">
                            <div class="card-body">
                                <h3 class="h6 fw-bold text-dark">{{ $item->nama }}</h3>
                                <p class="small text-secondary mb-0">{{ $item->deskripsi }}</p>
                            </div>
                        </div>
                    </a>
                </div>
            @endforeach
        </div>
    @endif
</section>
@endsection