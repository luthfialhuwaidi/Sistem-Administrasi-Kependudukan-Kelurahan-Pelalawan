@extends('layouts.publik')

@section('judul', 'Ajukan ' . $jenis->nama)

@section('isi')
<div class="container py-5" style="max-width: 820px;">
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb small">
            <li class="breadcrumb-item"><a href="{{ route('layanan.index') }}">Layanan</a></li>
            <li class="breadcrumb-item"><a href="{{ route('layanan.show', $jenis->slug) }}">{{ $jenis->nama }}</a></li>
            <li class="breadcrumb-item active" aria-current="page">Pengajuan</li>
        </ol>
    </nav>

    <h1 class="h3 fw-bold text-siap">Pengajuan {{ $jenis->nama }}</h1>

    @if ($jenis->perlu_konfirmasi)
        <div class="alert alert-warning small">
            Persyaratan layanan ini masih dalam proses konfirmasi dengan Kelurahan Pelalawan.
            Petugas dapat meminta Anda melengkapi dokumen.
        </div>
    @endif

    @if ($errors->has('umum'))
        <div class="alert alert-danger">{{ $errors->first('umum') }}</div>
    @elseif ($errors->any())
        <div class="alert alert-danger">Mohon periksa kembali isian yang ditandai merah.</div>
    @endif

    <form method="POST" action="{{ route('pengajuan.store', $jenis->slug) }}" data-form-pengajuan>
        @csrf

        <div class="card border-0 shadow-sm mb-4">
            <div class="card-body">
                <h2 class="h6 fw-bold mb-3">Data Pemohon</h2>

                <x-publik.field nama="nama_lengkap" label="Nama lengkap (sesuai KTP)" :wajib="true"
                                autocomplete="name" maxlength="120" />

                <div class="row">
                    <div class="col-md-6">
                        <x-publik.field nama="nik" label="NIK" :wajib="true"
                                        bantuan="16 angka sesuai KTP."
                                        inputmode="numeric" maxlength="16" autocomplete="off" />
                    </div>
                    <div class="col-md-6">
                        <x-publik.field nama="no_kk" label="Nomor Kartu Keluarga" :wajib="true"
                                        bantuan="16 angka sesuai Kartu Keluarga."
                                        inputmode="numeric" maxlength="16" autocomplete="off" />
                    </div>
                </div>

                <x-publik.field nama="no_hp" label="Nomor HP aktif" :wajib="true" tipe="tel"
                                bantuan="Contoh: 081234567890" inputmode="tel" autocomplete="tel" />

                <x-publik.field nama="alamat_ktp" label="Alamat sesuai KTP" :wajib="true" :textarea="true" />
                <x-publik.field nama="alamat_domisili" label="Alamat domisili saat ini"
                                bantuan="Isi hanya jika berbeda dengan alamat KTP." :textarea="true" />
            </div>
        </div>

        <div class="card border-0 shadow-sm mb-4">
            <div class="card-body">
                <h2 class="h6 fw-bold mb-3">Keperluan</h2>

                <x-publik.field nama="tujuan" label="Tujuan pengajuan" :wajib="true" maxlength="200" />

                @foreach ($fieldTambahan as $field)
                    @php
                        $nama = 'data_tambahan.' . $field['key'];
                        $tipe = $field['type'] ?? 'text';
                    @endphp
                    @if ($tipe === 'textarea')
                        <x-publik.field :nama="$nama" :label="$field['label']" :wajib="$field['wajib'] ?? false" :textarea="true" />
                    @else
                        <x-publik.field :nama="$nama" :label="$field['label']" :wajib="$field['wajib'] ?? false"
                                        :tipe="$tipe === 'number' ? 'number' : ($tipe === 'date' ? 'date' : 'text')" />
                    @endif
                @endforeach

                <x-publik.field nama="keterangan" label="Keterangan tambahan" :textarea="true" />
            </div>
        </div>

        <div class="card border-0 shadow-sm mb-4">
            <div class="card-body">
                <h2 class="h6 fw-bold">Dokumen Persyaratan</h2>
                <p class="small text-secondary">
                    Format JPG, PNG, atau PDF, maksimal {{ round(config('siap.dokumen.maks_kb') / 1024, 1) }} MB per berkas.
                    Pastikan foto jelas, terang, dan seluruh bagian dokumen terlihat.
                </p>

                @foreach ($persyaratan as $p)
                    @php $kunciToken = 'dokumen_token.' . $p->id; @endphp
                    <div class="border rounded p-3 mb-3"
                         data-unggah
                         data-url="{{ route('pengajuan.unggah', $jenis->slug) }}"
                         data-persyaratan="{{ $p->id }}">
                        <div class="d-flex justify-content-between gap-3">
                            <label class="fw-semibold" for="berkas-{{ $p->id }}">{{ $p->nama }}</label>
                            <span class="badge {{ $p->wajib ? 'text-bg-success' : 'text-bg-secondary' }} align-self-start">
                                {{ $p->wajib ? 'Wajib' : 'Opsional' }}
                            </span>
                        </div>
                        @if ($p->keterangan)
                            <div class="form-text mb-2">{{ $p->keterangan }}</div>
                        @endif

                        <input type="file" id="berkas-{{ $p->id }}" class="form-control"
                               accept=".jpg,.jpeg,.png,.pdf">
                        <input type="hidden" name="dokumen_token[{{ $p->id }}]" value="{{ old($kunciToken) }}">

                        <div data-status class="small mt-2">
                            @if (old($kunciToken))
                                <span class="text-success">✓ Berkas sudah diunggah sebelumnya.</span>
                            @endif
                        </div>
                        @error($kunciToken)
                            <div class="text-danger small mt-1">{{ $message }}</div>
                        @enderror
                    </div>
                @endforeach
            </div>
        </div>

        <div class="form-check mb-4">
            <input class="form-check-input @error('persetujuan') is-invalid @enderror" type="checkbox"
                   name="persetujuan" value="1" id="persetujuan" @checked(old('persetujuan'))>
            <label class="form-check-label" for="persetujuan">
                Saya menyatakan data yang saya isi benar dan menyetujui pemrosesan data pribadi saya
                (termasuk NIK dan No. KK) oleh Kelurahan Pelalawan hanya untuk keperluan layanan ini.
            </label>
            @error('persetujuan')
                <div class="invalid-feedback d-block">{{ $message }}</div>
            @enderror
        </div>

        <button type="submit" class="btn btn-siap btn-lg" data-kirim>Kirim Pengajuan</button>
    </form>
</div>
@endsection

@push('scripts')
    @vite('resources/js/pengajuan.js')
@endpush