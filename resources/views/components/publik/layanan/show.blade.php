@extends('layouts.publik')

@section('judul', $jenis->nama)

@section('isi')
<div class="container py-5">
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb small">
            <li class="breadcrumb-item"><a href="{{ route('layanan.index') }}">Layanan</a></li>
            <li class="breadcrumb-item active" aria-current="page">{{ $jenis->nama }}</li>
        </ol>
    </nav>

    <h1 class="h3 fw-bold text-siap">{{ $jenis->nama }}</h1>
    @if ($jenis->deskripsi)
        <p class="text-secondary">{{ $jenis->deskripsi }}</p>
    @endif
    @if ($jenis->estimasi_hari)
        <p class="small"><strong>Estimasi proses:</strong> {{ $jenis->estimasi_hari }} hari</p>
    @endif

    @if ($jenis->perlu_konfirmasi)
        <div class="alert alert-warning">
            Persyaratan layanan ini masih dalam proses konfirmasi dengan Kelurahan Pelalawan
            dan dapat berubah.
        </div>
    @endif

    <div class="card border-0 shadow-sm mb-4">
        <div class="card-body">
            <h2 class="h6 fw-bold">Dokumen yang perlu disiapkan</h2>
            <ul class="list-group list-group-flush">
                @foreach ($persyaratan as $p)
                    <li class="list-group-item px-0">
                        <div class="d-flex justify-content-between gap-3">
                            <span class="fw-semibold">{{ $p->nama }}</span>
                            <span class="badge {{ $p->wajib ? 'text-bg-success' : 'text-bg-secondary' }} align-self-start">
                                {{ $p->wajib ? 'Wajib' : 'Opsional' }}
                            </span>
                        </div>
                        @if ($p->keterangan)
                            <div class="small text-secondary">{{ $p->keterangan }}</div>
                        @endif
                    </li>
                @endforeach
            </ul>

            @if (! empty($jenis->field_tambahan))
                <h2 class="h6 fw-bold mt-4">Data tambahan yang akan diminta</h2>
                <p class="small text-secondary mb-0">
                    {{ collect($jenis->field_tambahan)->pluck('label')->implode(', ') }}
                </p>
            @endif
        </div>
    </div>

    <a href="{{ route('pengajuan.create', $jenis->slug) }}" class="btn btn-siap btn-lg">Ajukan Sekarang</a>
</div>
@endsection