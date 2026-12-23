@extends('layouts.publik')

@section('judul', 'Lacak Pengajuan')

@section('isi')
<div class="container py-5" style="max-width: 560px;">
    <h1 class="h3 fw-bold text-siap">Lacak Pengajuan</h1>
    <p class="text-secondary">
        Masukkan nomor pengajuan dan kode akses yang Anda terima saat mengirim pengajuan.
    </p>

    @if ($errors->has('umum'))
        <div class="alert alert-danger">{{ $errors->first('umum') }}</div>
    @endif

    <form method="POST" action="{{ route('lacak.cek') }}" class="card border-0 shadow-sm">
        @csrf
        <div class="card-body">
            <x-publik.field nama="nomor" label="Nomor pengajuan" :wajib="true"
                            bantuan="Contoh: SIAP-202612-A7K3QZ" autocomplete="off" />
            <x-publik.field nama="kode" label="Kode akses" :wajib="true"
                            bantuan="Contoh: K7M2-9QXP-4WTD" autocomplete="off" />
            <button type="submit" class="btn btn-siap">Lihat Status</button>
        </div>
    </form>

    <p class="small text-secondary mt-3">
        Kode akses hilang? Hubungi kantor Kelurahan Pelalawan agar petugas menerbitkan kode baru.
    </p>
</div>
@endsection