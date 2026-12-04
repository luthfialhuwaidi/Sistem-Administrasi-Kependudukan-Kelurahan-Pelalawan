@props([
    'nama',
    'label',
    'tipe' => 'text',
    'wajib' => false,
    'bantuan' => null,
    'textarea' => false,
    'baris' => 3,
])

@php
    // 'data_tambahan.nama_usaha' (untuk error/old) -> 'data_tambahan[nama_usaha]' (atribut name)
    $namaHtml = preg_replace('/\.([^.]+)/', '[$1]', $nama);
    $id = 'f-' . str_replace(['.', '[', ']'], '-', $nama);
@endphp

<div class="mb-3">
    <label for="{{ $id }}" class="form-label fw-semibold">
        {{ $label }} @if ($wajib)<span class="text-danger">*</span>@endif
    </label>

    @if ($textarea)
        <textarea id="{{ $id }}" name="{{ $namaHtml }}" rows="{{ $baris }}"
                  class="form-control @error($nama) is-invalid @enderror"
                  {{ $attributes }}>{{ old($nama) }}</textarea>
    @else
        <input type="{{ $tipe }}" id="{{ $id }}" name="{{ $namaHtml }}" value="{{ old($nama) }}"
               class="form-control @error($nama) is-invalid @enderror"
               {{ $attributes }}>
    @endif

    @if ($bantuan)
        <div class="form-text">{{ $bantuan }}</div>
    @endif

    @error($nama)
        <div class="invalid-feedback d-block">{{ $message }}</div>
    @enderror
</div>