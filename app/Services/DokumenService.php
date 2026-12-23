<?php

namespace App\Services;

use App\Enums\StatusPengajuan;
use App\Exceptions\DokumenException;
use App\Models\DokumenPengajuan;
use App\Models\Pengajuan;
use App\Models\PersyaratanSurat;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use JsonException;
use Throwable;

class DokumenService
{
    /** Dokumen hanya boleh dilampirkan/diganti pada status ini. */
    private const STATUS_BOLEH_UNGGAH = [
        StatusPengajuan::Diajukan,
        StatusPengajuan::PerluPerbaikan,
    ];

    private const KOLOM_HASIL_AI = [
        'status_proses', 'label', 'confidence', 'probabilitas',
        'model_version', 'inference_ms', 'rekomendasi',
    ];

    public function __construct(private readonly CnnService $cnn)
    {
    }

    /**
     * Tahap 1: validasi dan simpan file di folder sementara (tmp/), lalu (untuk gambar pada
     * persyaratan yang meminta) jalankan pemeriksaan kualitas gambar oleh CNN. Hasil CNN ikut
     * dienkripsi di dalam token sehingga tidak dapat dipalsukan oleh klien.
     *
     * @return array{token: string, hash: string, mime: string, ukuran: int, nama_asli: string, analisis: array<string, mixed>|null}
     */
    public function simpanSementara(PersyaratanSurat $persyaratan, UploadedFile $file): array
    {
        $info = $this->periksaFile($file);
        $namaAcak = Str::random(40) . '.' . $info['ekstensi'];

        $path = $this->disk()->putFileAs('tmp', $file, $namaAcak);

        if ($path === false) {
            throw DokumenException::uploadGagal();
        }

        $namaAsli = $this->bersihkanNama($file->getClientOriginalName());

        // Pemeriksaan kualitas gambar oleh CNN: hanya gambar, dan hanya persyaratan yang memintanya.
        $analisis = null;

        if ($persyaratan->perlu_cek_ai && str_starts_with($info['mime'], 'image/')) {
            $analisis = $this->cnn->analisis($this->pathAbsolut($path));
        }

        $payload = [
            'path' => $path,
            'persyaratan_id' => $persyaratan->id,
            'mime' => $info['mime'],
            'ukuran' => $info['ukuran'],
            'hash' => $info['hash'],
            'nama_asli' => $namaAsli,
            'analisis' => $analisis,
            'kedaluwarsa' => now()->addHours((int) config('siap.dokumen.tmp_berlaku_jam'))->getTimestamp(),
        ];

        return [
            'token' => Crypt::encryptString(json_encode($payload, JSON_THROW_ON_ERROR)),
            'hash' => $info['hash'],
            'mime' => $info['mime'],
            'ukuran' => $info['ukuran'],
            'nama_asli' => $namaAsli,
            'analisis' => $analisis,
        ];
    }

    /**
     * Tahap 2: lampirkan unggahan sementara ke pengajuan. Menangani penggantian versi:
     * dokumen aktif lama dinonaktifkan (tidak dihapus), dokumen baru menjadi aktif.
     *
     * @param  array<string, mixed>|null  $hasilAnalisis  hasil CNN; bila kosong dipakai yang terbawa token
     */
    public function lampirkan(
        Pengajuan $pengajuan,
        PersyaratanSurat $persyaratan,
        string $token,
        ?array $hasilAnalisis = null,
        bool $hapusSementara = true,
    ): DokumenPengajuan {
        $data = $this->bacaToken($token, $persyaratan);

        if ($hasilAnalisis === null && is_array($data['analisis'] ?? null)) {
            $hasilAnalisis = $data['analisis'];
        }

        if ((int) $persyaratan->jenis_surat_id !== (int) $pengajuan->jenis_surat_id) {
            throw DokumenException::persyaratanTidakSesuai();
        }

        $disk = $this->disk();
        $pathAkhir = null;

        try {
            $dokumen = DB::transaction(function () use ($pengajuan, $persyaratan, $data, $hasilAnalisis, $disk, &$pathAkhir): DokumenPengajuan {
                $terkini = Pengajuan::query()->lockForUpdate()->findOrFail($pengajuan->id);

                if (! in_array($terkini->status, self::STATUS_BOLEH_UNGGAH, true)) {
                    throw DokumenException::statusTidakMengizinkan($terkini->status);
                }

                $riwayat = DokumenPengajuan::query()
                    ->where('pengajuan_id', $terkini->id)
                    ->where('persyaratan_id', $persyaratan->id);

                $versi = ((int) (clone $riwayat)->max('versi')) + 1;

                // Nonaktifkan dulu, baru sisipkan yang baru (constraint satu-aktif).
                (clone $riwayat)->where('aktif', true)->update(['aktif' => false]);

                $pathAkhir = "pengajuan/{$terkini->id}/" . basename($data['path']);
                $disk->copy($data['path'], $pathAkhir);

                $dokumen = DokumenPengajuan::create([
                    'pengajuan_id' => $terkini->id,
                    'persyaratan_id' => $persyaratan->id,
                    'path' => $pathAkhir,
                    'nama_asli' => $data['nama_asli'],
                    'mime' => $data['mime'],
                    'ukuran' => $data['ukuran'],
                    'hash_sha256' => $data['hash'],
                    'versi' => $versi,
                    'aktif' => true,
                ]);

                if ($hasilAnalisis !== null) {
                    $dokumen->hasilAnalisis()->create(Arr::only($hasilAnalisis, self::KOLOM_HASIL_AI));
                }

                return $dokumen;
            });
        } catch (Throwable $e) {
            // Gagal: hapus salinan akhir; file tmp tetap ada sehingga token masih bisa dipakai ulang.
            if ($pathAkhir !== null && $disk->exists($pathAkhir)) {
                $disk->delete($pathAkhir);
            }

            throw $e;
        }

        if ($hapusSementara) {
            $disk->delete($data['path']);
        }

        return $dokumen;
    }

    /** Hapus file sementara milik sebuah token (dipanggil setelah pengajuan berhasil dibuat). */
    public function hapusSementara(string $token): void
    {
        try {
            $data = json_decode(Crypt::decryptString($token), true, 512, JSON_THROW_ON_ERROR);
        } catch (DecryptException | JsonException) {
            return;
        }

        $path = is_array($data) ? ($data['path'] ?? null) : null;

        if (is_string($path) && str_starts_with($path, 'tmp/') && ! str_contains($path, '..')) {
            $this->disk()->delete($path);
        }
    }

    /** Bersihkan berkas akhir suatu pengajuan yang gagal dibuat (transaksi dibatalkan). */
    public function hapusBerkasPengajuan(int $pengajuanId): void
    {
        $this->disk()->deleteDirectory("pengajuan/{$pengajuanId}");
    }

    /**
     * Persyaratan wajib yang belum punya dokumen aktif pada pengajuan.
     *
     * @return Collection<int, PersyaratanSurat>
     */
    public function persyaratanWajibBelumTerpenuhi(Pengajuan $pengajuan): Collection
    {
        $terpenuhi = $pengajuan->dokumenAktif()->pluck('persyaratan_id');

        return PersyaratanSurat::query()
            ->where('jenis_surat_id', $pengajuan->jenis_surat_id)
            ->where('wajib', true)
            ->whereNotIn('id', $terpenuhi)
            ->orderBy('urutan')
            ->get();
    }
        /**
     * Hapus berkas akhir tertentu (dipakai saat perbaikan gagal di tengah jalan).
     *
     * @param  array<int, string>  $paths
     */
    public function hapusBerkas(array $paths): void
    {
        foreach ($paths as $path) {
            if (is_string($path) && str_starts_with($path, 'pengajuan/') && ! str_contains($path, '..')) {
                $this->disk()->delete($path);
            }
        }
    }

    /** Hapus file sementara yang sudah lewat masa berlaku. Mengembalikan jumlah yang dihapus. */
    public function bersihkanSementara(): int
    {
        $batas = now()->subHours((int) config('siap.dokumen.tmp_berlaku_jam'))->getTimestamp();
        $disk = $this->disk();
        $dihapus = 0;

        foreach ($disk->files('tmp') as $path) {
            if ($disk->lastModified($path) < $batas) {
                $disk->delete($path);
                $dihapus++;
            }
        }

        return $dihapus;
    }

    /** @return array{mime: string, ekstensi: string, ukuran: int, hash: string} */
    private function periksaFile(UploadedFile $file): array
    {
        if (! $file->isValid()) {
            throw DokumenException::uploadGagal();
        }

        $maksKb = (int) config('siap.dokumen.maks_kb');
        $ukuran = $file->getSize();

        if ($ukuran === false || $ukuran <= 0) {
            throw DokumenException::berkasTidakValid();
        }

        if ($ukuran > $maksKb * 1024) {
            throw DokumenException::terlaluBesar($maksKb);
        }

        // Jenis berkas dibaca dari ISI file, bukan dari klaim klien.
        $mime = (string) $file->getMimeType();
        $diizinkan = (array) config('siap.dokumen.tipe_diizinkan');

        if (! isset($diizinkan[$mime])) {
            throw DokumenException::tipeTidakDiizinkan();
        }

        $path = (string) $file->getRealPath();

        if (str_starts_with($mime, 'image/')) {
            if (@getimagesize($path) === false) {
                throw DokumenException::berkasTidakValid();
            }
        } elseif (file_get_contents($path, false, null, 0, 5) !== '%PDF-') {
            throw DokumenException::berkasTidakValid();
        }

        return [
            'mime' => $mime,
            'ekstensi' => $diizinkan[$mime],
            'ukuran' => (int) $ukuran,
            'hash' => hash_file('sha256', $path),
        ];
    }

    /** @return array<string, mixed> */
    private function bacaToken(string $token, PersyaratanSurat $persyaratan): array
    {
        try {
            $data = json_decode(Crypt::decryptString($token), true, 512, JSON_THROW_ON_ERROR);
        } catch (DecryptException | JsonException) {
            throw DokumenException::tokenTidakValid();
        }

        if (! is_array($data)) {
            throw DokumenException::tokenTidakValid();
        }

        if ((int) ($data['kedaluwarsa'] ?? 0) < now()->getTimestamp()) {
            throw DokumenException::tokenKedaluwarsa();
        }

        $path = $data['path'] ?? null;

        if (
            (int) ($data['persyaratan_id'] ?? 0) !== (int) $persyaratan->id
            || ! is_string($path)
            || ! str_starts_with($path, 'tmp/')
            || str_contains($path, '..')
            || ! $this->disk()->exists($path)   // sudah dipakai atau sudah dibersihkan
        ) {
            throw DokumenException::tokenTidakValid();
        }

        return $data;
    }

    /** Nama asli hanya untuk tampilan; tidak pernah dipakai sebagai nama/jalur file. */
    private function bersihkanNama(string $nama): string
    {
        $nama = basename(str_replace('\\', '/', $nama));
        $nama = trim(preg_replace('/[^\pL\pN\s._-]/u', '', $nama) ?? '');

        return Str::limit($nama !== '' ? $nama : 'dokumen', 120, '');
    }

    private function pathAbsolut(string $path): string
    {
        return Storage::disk((string) config('siap.dokumen.disk'))->path($path);
    }

    private function disk(): Filesystem
    {
        return Storage::disk((string) config('siap.dokumen.disk'));
    }
}