@extends('layouts.publik')

@section('judul', 'Layanan')

@section('isi')
<div class="container py-5">
    <h1 class="h3 fw-bold text-siap">Layanan Administrasi</h1>
    <p class="text-secondary">Pilih jenis surat yang ingin Anda ajukan.</p>

    @if ($layanan->contains('perlu_konfirmasi', true))
        <div class="alert alert-warning">
            Persyaratan beberapa layanan masih dalam proses konfirmasi dengan Kelurahan Pelalawan
            dan dapat berubah. Pastikan kembali kepada petugas kelurahan bila ragu.
        </div>
    @endif

    @if ($layanan->isEmpty())
        <div class="alert alert-secondary">Belum ada layanan yang tersedia.</div>
    @else
        <div class="row g-3">
            @foreach ($layanan as $item)
                <div class="col-md-6 col-lg-4">
                    <div class="card h-100 border-0 shadow-sm kartu-layanan">
                        <div class="card-body d-flex flex-column">
                            <h2 class="h6 fw-bold">{{ $item->nama }}</h2>
                            <p class="small text-secondary">{{ $item->deskripsi }}</p>
                            @if ($item->perlu_konfirmasi)
                                <span class="badge text-bg-warning align-self-start mb-2">Persyaratan belum dikonfirmasi</span>
                            @endif
                            <a href="{{ route('layanan.show', $item->slug) }}"
                               class="btn btn-outline-siap btn-sm mt-auto align-self-start">Lihat persyaratan</a>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>
    @endif
</div>
@endsection