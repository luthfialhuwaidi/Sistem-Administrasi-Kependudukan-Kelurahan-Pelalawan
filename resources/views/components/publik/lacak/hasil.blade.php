@extends('layouts.publik')

@section('judul', 'Status Pengajuan')

@section('isi')
@php
    $status = $p->status;
    $kelas = ['gray' => 'secondary'][$status->warna()] ?? $status->warna();
    $alasan = $p->histori->first(fn ($h) => $h->ke_status === \App\Enums\StatusPengajuan::Ditolak)?->catatan;
    $perluPerbaikan = $status === \App\Enums\StatusPengajuan::PerluPerbaikan;
@endphp

<div class="container py-5" style="max-width: 820px;">

    @if (session('sukses'))
        <div class="alert alert-success">{{ session('sukses') }}</div>
    @endif
    @if ($errors->has('umum'))
        <div class="alert alert-danger">{{ $errors->first('umum') }}</div>
    @elseif ($errors->any())
        <div class="alert alert-danger">{{ $errors->first() }}</div>
    @endif

    <div class="d-flex justify-content-between align-items-start mb-3">
        <h1 class="h3 fw-bold text-siap mb-0">Status Pengajuan</h1>
        <form method="POST" action="{{ route('lacak.keluar') }}">
            @csrf
            <button type="submit" class="btn btn-sm btn-outline-secondary">Keluar</button>
        </form>
    </div>

    <div class="card border-0 shadow-sm mb-4">
        <div class="card-body">
            <div class="row g-3">
                <div class="col-md-6">
                    <div class="small text-secondary">Nomor pengajuan</div>
                    <div class="fw-bold">{{ $p->nomor_pengajuan }}</div>
                </div>
                <div class="col-md-6">
                    <div class="small text-secondary">Layanan</div>
                    <div class="fw-bold">{{ $p->jenisSurat?->nama }}</div>
                </div>
                <div class="col-md-6">
                    <div class="small text-secondary">Diajukan</div>
                    <div>{{ $p->diajukan_at?->translatedFormat('d F Y, H:i') }}</div>
                </div>
                <div class="col-md-6">
                    <div class="small text-secondary">Status</div>
                    <span class="badge text-bg-{{ $kelas }} fs-6">{{ $status->label() }}</span>
                </div>
            </div>
            <hr>
            <p class="mb-0">{{ $status->keteranganPemohon() }}</p>
        </div>
    </div>

    @if ($status === \App\Enums\StatusPengajuan::Ditolak && $alasan)
        <div class="alert alert-danger">
            <strong>Alasan penolakan:</strong> {{ $alasan }}
        </div>
    @endif

    @if ($p->catatanPerbaikan->isNotEmpty())
        <div class="card border-0 shadow-sm mb-4">
            <div class="card-body">
                <h2 class="h6 fw-bold">Catatan Petugas</h2>
                <ul class="list-group list-group-flush">
                    @foreach ($p->catatanPerbaikan as $c)
                        <li class="list-group-item px-0 d-flex justify-content-between gap-3">
                            <span>{{ $c->isi }}</span>
                            <span class="badge text-bg-{{ $c->sudah_dipenuhi ? 'success' : 'warning' }} align-self-start">
                                {{ $c->sudah_dipenuhi ? 'Sudah dipenuhi' : 'Belum dipenuhi' }}
                            </span>
                        </li>
                    @endforeach
                </ul>
            </div>
        </div>
    @endif

    @if ($perluPerbaikan)
        <div class="card border-warning shadow-sm mb-4">
            <div class="card-body">
                <h2 class="h6 fw-bold">Ganti Dokumen</h2>
                <p class="small text-secondary">
                    Unggah hanya dokumen yang diminta untuk diganti. Format JPG, PNG, atau PDF,
                    maksimal {{ round(config('siap.dokumen.maks_kb') / 1024, 1) }} MB per berkas.
                </p>

                <form method="POST" action="{{ route('lacak.perbaiki') }}" data-form-pengajuan>
                    @csrf

                    @foreach ($p->jenisSurat->persyaratan as $syarat)
                        @php $aktif = $p->dokumenAktif->firstWhere('persyaratan_id', $syarat->id); @endphp
                        <div class="border rounded p-3 mb-3"
                             data-unggah
                             data-url="{{ route('pengajuan.unggah', $p->jenisSurat->slug) }}"
                             data-persyaratan="{{ $syarat->id }}">
                            <label class="fw-semibold" for="berkas-{{ $syarat->id }}">{{ $syarat->nama }}</label>
                            @if ($aktif)
                                <div class="form-text mb-2">
                                    Berkas saat ini: {{ $aktif->nama_asli }} (versi {{ $aktif->versi }})
                                </div>
                            @endif
                            <input type="file" id="berkas-{{ $syarat->id }}" class="form-control"
                                   accept=".jpg,.jpeg,.png,.pdf">
                            <input type="hidden" name="dokumen_token[{{ $syarat->id }}]" value="">
                            <div data-status class="small mt-2"></div>
                        </div>
                    @endforeach

                    <button type="submit" class="btn btn-siap" data-kirim>Kirim Perbaikan</button>
                </form>
            </div>
        </div>
    @endif

    <div class="card border-0 shadow-sm mb-4">
        <div class="card-body">
            <h2 class="h6 fw-bold">Dokumen Anda</h2>
            @if ($p->dokumenAktif->isEmpty())
                <p class="small text-secondary mb-0">Belum ada dokumen.</p>
            @else
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead>
                            <tr><th>Persyaratan</th><th>Berkas</th><th>Pemeriksaan otomatis</th></tr>
                        </thead>
                        <tbody>
                            @foreach ($p->dokumenAktif as $d)
                                <tr>
                                    <td>{{ $d->persyaratan?->nama }}</td>
                                    <td>{{ $d->nama_asli }} <span class="text-secondary">(versi {{ $d->versi }})</span></td>
                                    <td class="small">
                                        @if ($d->hasilTerbaru && $d->hasilTerbaru->status_proses === 'ok')
                                            {{ $d->hasilTerbaru->rekomendasi }}
                                        @else
                                            <span class="text-secondary">Belum diperiksa otomatis</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </div>

    <div class="card border-0 shadow-sm">
        <div class="card-body">
            <h2 class="h6 fw-bold">Riwayat</h2>
            <ul class="list-unstyled mb-0">
                @foreach ($p->histori as $h)
                    <li class="d-flex gap-3 py-1">
                        <span class="text-secondary small" style="min-width: 150px;">
                            {{ $h->created_at?->translatedFormat('d M Y, H:i') }}
                        </span>
                        <span>{{ $h->ke_status->label() }}</span>
                    </li>
                @endforeach
            </ul>
        </div>
    </div>
</div>
@endsection

@if ($perluPerbaikan)
    @push('scripts')
        @vite('resources/js/pengajuan.js')
    @endpush
@endif