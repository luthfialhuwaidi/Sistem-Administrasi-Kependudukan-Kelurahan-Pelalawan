@extends('layouts.publik')

@section('judul', 'Pengajuan Berhasil')

@section('isi')
@php
    $menit = 10;
@endphp

<div class="container py-5" style="max-width: 720px;">
<div class="container py-5" style="max-width: 720px;">
    <div class="alert alert-success">
        <strong>Pengajuan Anda berhasil dikirim.</strong> Petugas kelurahan akan memeriksa berkas Anda.
    </div>

    <div class="card border-0 shadow-sm mb-4">
        <div class="card-body text-center py-4">
            <div class="text-secondary small">Nomor Pengajuan</div>
            <div class="kode-akses mb-2">{{ $nomor }}</div>
            <button type="button" class="btn btn-outline-siap btn-sm no-print" data-salin="{{ $nomor }}">Salin nomor</button>

            <hr class="my-4">

            <div class="text-secondary small">Kode Akses Rahasia</div>
            <div class="kode-akses mb-2">{{ $kode }}</div>
            <button type="button" class="btn btn-outline-siap btn-sm no-print" data-salin="{{ $kode }}">Salin kode</button>
        </div>
    </div>

    <div class="alert alert-warning">
        <strong>Simpan sekarang.</strong> Kode akses hanya ditampilkan di halaman ini dan akan hilang
        setelah {{ $menit }} menit atau saat Anda meninggalkan halaman. Nomor dan kode dibutuhkan untuk
        memantau pengajuan. Jangan membagikan kode kepada siapa pun. Jika kode hilang, hubungi kantor kelurahan.
    </div>

    <div class="d-flex gap-2 no-print">
        <button type="button" class="btn btn-siap" onclick="window.print()">Cetak</button>
        <a href="{{ route('beranda') }}" class="btn btn-outline-secondary">Kembali ke Beranda</a>
        <a href="{{ route('lacak.form') }}" class="btn btn-outline-siap">Lacak Pengajuan</a>
    </div>
</div>
@endsection

@push('scripts')
<script>
    document.querySelectorAll('[data-salin]').forEach((tombol) => {
        tombol.addEventListener('click', async () => {
            const awal = tombol.textContent;
            try {
                await navigator.clipboard.writeText(tombol.dataset.salin);
                tombol.textContent = 'Tersalin ✓';
            } catch {
                tombol.textContent = 'Salin manual';
            }
            setTimeout(() => { tombol.textContent = awal; }, 1800);
        });
    });
</script>
@endpush