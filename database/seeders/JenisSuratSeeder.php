<?php

namespace Database\Seeders;

use App\Models\JenisSurat;
use App\Models\PersyaratanSurat;
use Illuminate\Database\Seeder;

/**
 * DATA AWAL (DRAFT): jenis surat dan persyaratan UMUM, belum dikonfirmasi
 * Kelurahan Pelalawan. Semua bertanda perlu_konfirmasi = true.
 * Jangan dianggap sebagai persyaratan resmi. Kelola lewat Filament.
 *
 * Seeder ini aman dijalankan ulang: data yang sudah ada TIDAK ditimpa
 * (perubahan admin di Filament terlindungi), termasuk yang sudah di-soft-delete.
 *
 * Format field_tambahan: [{"key":"..","label":"..","type":"text|textarea|number|date","wajib":true}]
 */
class JenisSuratSeeder extends Seeder
{
    public function run(): void
    {
        $ktp = $this->dok('Foto/scan KTP', 'Seluruh bagian KTP terlihat jelas dan tidak terpotong.');
        $kk = $this->dok('Foto/scan Kartu Keluarga', 'Seluruh bagian Kartu Keluarga terlihat jelas dan tidak terpotong.');
        $rt = $this->dok('Surat pengantar RT/RW', 'Foto/scan surat pengantar dari RT/RW setempat.');

        $layanan = [
            [
                'nama' => 'Surat Keterangan Domisili',
                'slug' => 'surat-keterangan-domisili',
                'deskripsi' => 'Surat yang menerangkan tempat tinggal pemohon.',
                'field_tambahan' => null,
                'persyaratan' => [$ktp, $kk, $rt],
            ],
            [
                'nama' => 'Surat Pengantar SKCK',
                'slug' => 'surat-pengantar-skck',
                'deskripsi' => 'Surat pengantar untuk pengurusan SKCK.',
                'field_tambahan' => null,
                'persyaratan' => [
                    $ktp, $kk, $rt,
                    $this->dok('Pas foto', 'Pas foto terbaru, jelas dan tidak buram.', cekAi: false),
                ],
            ],
            [
                'nama' => 'Surat Keterangan Usaha',
                'slug' => 'surat-keterangan-usaha',
                'deskripsi' => 'Surat yang menerangkan bahwa pemohon memiliki usaha.',
                'field_tambahan' => [
                    ['key' => 'nama_usaha', 'label' => 'Nama Usaha', 'type' => 'text', 'wajib' => true],
                    ['key' => 'jenis_usaha', 'label' => 'Jenis Usaha', 'type' => 'text', 'wajib' => true],
                    ['key' => 'alamat_usaha', 'label' => 'Alamat Usaha', 'type' => 'textarea', 'wajib' => true],
                ],
                'persyaratan' => [
                    $ktp, $kk, $rt,
                    $this->dok('Foto tempat usaha', 'Foto yang memperlihatkan tempat usaha.', cekAi: false),
                ],
            ],
            [
                'nama' => 'Surat Keterangan Tidak Mampu (SKTM)',
                'slug' => 'surat-keterangan-tidak-mampu',
                'deskripsi' => 'Surat yang menerangkan kondisi ekonomi pemohon.',
                'field_tambahan' => null,
                'persyaratan' => [$ktp, $kk, $rt],
            ],
            [
                'nama' => 'Surat Keterangan Penghasilan',
                'slug' => 'surat-keterangan-penghasilan',
                'deskripsi' => 'Surat yang menerangkan penghasilan pemohon.',
                'field_tambahan' => [
                    ['key' => 'pekerjaan', 'label' => 'Pekerjaan', 'type' => 'text', 'wajib' => true],
                    ['key' => 'penghasilan_per_bulan', 'label' => 'Penghasilan per Bulan (Rp)', 'type' => 'number', 'wajib' => true],
                ],
                'persyaratan' => [$ktp, $kk, $rt],
            ],
            [
                'nama' => 'Surat Pengantar Nikah',
                'slug' => 'surat-pengantar-nikah',
                'deskripsi' => 'Surat pengantar untuk keperluan pernikahan.',
                'field_tambahan' => null,
                'persyaratan' => [
                    $ktp, $kk, $rt,
                    $this->dok('Akta kelahiran atau ijazah', 'Foto/scan yang jelas dan tidak terpotong.'),
                    $this->dok('Pas foto', 'Pas foto terbaru, jelas dan tidak buram.', cekAi: false),
                ],
            ],
        ];

        foreach ($layanan as $indeks => $item) {
            $jenis = JenisSurat::withTrashed()->firstOrCreate(
                ['slug' => $item['slug']],
                [
                    'nama' => $item['nama'],
                    'deskripsi' => $item['deskripsi'],
                    'estimasi_hari' => null, // belum diketahui, jangan dikarang
                    'field_tambahan' => $item['field_tambahan'],
                    'aktif' => true,
                    'perlu_konfirmasi' => true,
                    'urutan' => $indeks + 1,
                ]
            );

            foreach ($item['persyaratan'] as $i => $p) {
                PersyaratanSurat::withTrashed()->firstOrCreate(
                    ['jenis_surat_id' => $jenis->id, 'nama' => $p['nama']],
                    [
                        'keterangan' => $p['keterangan'],
                        'wajib' => $p['wajib'],
                        'perlu_cek_ai' => $p['perlu_cek_ai'],
                        'perlu_konfirmasi' => true,
                        'urutan' => $i + 1,
                    ]
                );
            }
        }
    }

    private function dok(string $nama, string $keterangan, bool $cekAi = true, bool $wajib = true): array
    {
        return [
            'nama' => $nama,
            'keterangan' => $keterangan,
            'perlu_cek_ai' => $cekAi,
            'wajib' => $wajib,
        ];
    }
}