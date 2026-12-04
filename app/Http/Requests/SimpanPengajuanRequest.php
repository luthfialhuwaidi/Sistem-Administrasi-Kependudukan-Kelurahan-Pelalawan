<?php

namespace App\Http\Requests;

use App\Models\JenisSurat;
use Illuminate\Foundation\Http\FormRequest;

class SimpanPengajuanRequest extends FormRequest
{
    private ?JenisSurat $jenisSurat = null;

    public function authorize(): bool
    {
        return true;
    }

    /** Jenis surat aktif dari URL; 404 jika tidak ada atau nonaktif. */
    public function jenis(): JenisSurat
    {
        return $this->jenisSurat ??= JenisSurat::aktif()
            ->where('slug', $this->route('slug'))
            ->firstOrFail();
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'nik' => $this->hanyaAngka($this->input('nik')),
            'no_kk' => $this->hanyaAngka($this->input('no_kk')),
            'no_hp' => $this->bersihkanHp($this->input('no_hp')),
        ]);
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        $aturan = [
            'nama_lengkap' => ['required', 'string', 'min:3', 'max:120'],
            'nik' => ['required', 'digits:16'],
            'no_kk' => ['required', 'digits:16'],
            'no_hp' => ['required', 'regex:/^(?:\+62|62|0)8[1-9][0-9]{6,10}$/'],
            'alamat_ktp' => ['required', 'string', 'min:10', 'max:500'],
            'alamat_domisili' => ['nullable', 'string', 'max:500'],
            'tujuan' => ['required', 'string', 'min:3', 'max:200'],
            'keterangan' => ['nullable', 'string', 'max:1000'],
            'persetujuan' => ['accepted'],
        ];

        foreach ($this->jenis()->field_tambahan ?? [] as $field) {
            $aturan["data_tambahan.{$field['key']}"] = $this->aturanField($field);
        }

        foreach ($this->jenis()->persyaratan as $p) {
            $aturan["dokumen_token.{$p->id}"] = [$p->wajib ? 'required' : 'nullable', 'string', 'max:4000'];
        }

        return $aturan;
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'required' => ':attribute wajib diisi.',
            'string' => ':attribute tidak valid.',
            'digits' => ':attribute harus terdiri dari :digits angka.',
            'regex' => 'Format :attribute tidak valid.',
            'min.string' => ':attribute minimal :min karakter.',
            'max.string' => ':attribute maksimal :max karakter.',
            'numeric' => ':attribute harus berupa angka.',
            'min.numeric' => ':attribute tidak boleh kurang dari :min.',
            'max.numeric' => ':attribute terlalu besar.',
            'date' => ':attribute bukan tanggal yang valid.',
            'accepted' => 'Anda harus menyetujui pemrosesan data untuk melanjutkan.',
            'dokumen_token.*.required' => ':attribute wajib diunggah.',
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        $nama = [
            'nama_lengkap' => 'Nama lengkap',
            'nik' => 'NIK',
            'no_kk' => 'Nomor KK',
            'no_hp' => 'Nomor HP',
            'alamat_ktp' => 'Alamat sesuai KTP',
            'alamat_domisili' => 'Alamat domisili',
            'tujuan' => 'Tujuan pengajuan',
            'keterangan' => 'Keterangan tambahan',
            'persetujuan' => 'Persetujuan',
        ];

        foreach ($this->jenis()->field_tambahan ?? [] as $field) {
            $nama["data_tambahan.{$field['key']}"] = $field['label'] ?? $field['key'];
        }

        foreach ($this->jenis()->persyaratan as $p) {
            $nama["dokumen_token.{$p->id}"] = 'Dokumen "' . $p->nama . '"';
        }

        return $nama;
    }

    /** @return array<string, mixed> */
    public function dataPemohon(): array
    {
        $data = $this->safe()->only([
            'nama_lengkap', 'nik', 'no_kk', 'no_hp', 'alamat_ktp',
            'alamat_domisili', 'tujuan', 'keterangan',
        ]);

        $data['data_tambahan'] = $this->validated('data_tambahan') ?: null;

        return $data;
    }

    /** @return array<int, string> [persyaratan_id => token] */
    public function tokenDokumen(): array
    {
        $hasil = [];

        foreach ((array) $this->validated('dokumen_token', []) as $id => $token) {
            if (is_string($token) && $token !== '') {
                $hasil[(int) $id] = $token;
            }
        }

        return $hasil;
    }

    /** @param  array<string, mixed>  $field */
    private function aturanField(array $field): array
    {
        $dasar = ($field['wajib'] ?? false) ? ['required'] : ['nullable'];

        return match ($field['type'] ?? 'text') {
            'textarea' => [...$dasar, 'string', 'max:1000'],
            'number' => [...$dasar, 'numeric', 'min:0', 'max:999999999999'],
            'date' => [...$dasar, 'date'],
            default => [...$dasar, 'string', 'max:200'],
        };
    }

    private function hanyaAngka(mixed $nilai): mixed
    {
        return is_string($nilai) ? preg_replace('/\D/', '', $nilai) : $nilai;
    }

    private function bersihkanHp(mixed $nilai): mixed
    {
        return is_string($nilai) ? preg_replace('/[\s.\-]/', '', $nilai) : $nilai;
    }
}