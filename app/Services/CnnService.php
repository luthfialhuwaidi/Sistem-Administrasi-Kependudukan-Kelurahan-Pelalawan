<?php

namespace App\Services;

use Illuminate\Support\Facades\Log;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;
use Throwable;

/**
 * Memanggil ai/predict.py (ONNX Runtime) untuk memeriksa KUALITAS gambar dokumen.
 * Hasilnya rekomendasi awal; BUKAN verifikasi keaslian atau kebenaran dokumen.
 */
class CnnService
{
    public const LABEL = ['good', 'blurry', 'cropped', 'low_light', 'glare'];

    private const REKOMENDASI = [
        'good' => 'Dokumen layak diperiksa.',
        'blurry' => 'Gambar terlalu buram. Foto ulang dengan tangan stabil dan pastikan fokus pada dokumen.',
        'cropped' => 'Sebagian dokumen tampak terpotong. Pastikan seluruh sisi dokumen terlihat.',
        'low_light' => 'Gambar terlalu gelap. Foto ulang di tempat yang lebih terang.',
        'glare' => 'Ada pantulan cahaya yang menutupi dokumen. Hindari lampu atau blitz yang mengenai langsung.',
    ];

    /**
     * @return array<string, mixed>|null  null jika fitur dimatikan; selain itu bentuknya
     *                                    sama dengan kolom tabel hasil_analisis_ai
     */
    public function analisis(string $pathAbsolut): ?array
    {
        if (! config('siap.cnn.aktif')) {
            return null;
        }

        $python = (string) config('siap.cnn.python');
        $skrip = (string) config('siap.cnn.script');

        if (! is_file($python) || ! is_file($skrip)) {
            Log::warning('CNN: Python atau skrip tidak ditemukan.', ['python' => $python, 'skrip' => $skrip]);

            return $this->gagal('gagal');
        }

        // Argumen berupa array (tanpa shell); jalur file berasal dari sistem, bukan dari pengguna.
        $proses = new Process(
            [$python, $skrip, $pathAbsolut],
            base_path(),
            ['PYTHONIOENCODING' => 'utf-8', 'PYTHONUTF8' => '1'],
            null,
            (float) config('siap.cnn.timeout'),
        );

        try {
            $proses->run();
        } catch (ProcessTimedOutException) {
            Log::warning('CNN: batas waktu terlampaui.');

            return $this->gagal('timeout');
        } catch (Throwable $e) {
            Log::warning('CNN: proses tidak dapat dijalankan.', ['error' => $e->getMessage()]);

            return $this->gagal('gagal');
        }

        if (! $proses->isSuccessful()) {
            Log::warning('CNN: skrip berakhir dengan kesalahan.', [
                'kode' => $proses->getExitCode(),
                'stderr' => mb_substr($proses->getErrorOutput(), 0, 500),
            ]);
        }

        return $this->dariKeluaran($proses->getOutput());
    }

    /**
     * Memvalidasi keluaran JSON predict.py. Apa pun yang tidak sesuai kontrak dianggap gagal.
     *
     * @return array<string, mixed>
     */
    public function dariKeluaran(string $json): array
    {
        $data = json_decode($json, true);

        if (! is_array($data) || ($data['ok'] ?? false) !== true) {
            return $this->gagal('gagal');
        }

        $item = $data['hasil'][0] ?? null;

        if (! is_array($item) || ($item['ok'] ?? false) !== true) {
            return $this->gagal('gagal');
        }

        $label = $item['label'] ?? null;
        $confidence = $item['confidence'] ?? null;

        if (
            ! in_array($label, self::LABEL, true)
            || ! is_numeric($confidence)
            || $confidence < 0
            || $confidence > 1
        ) {
            return $this->gagal('gagal');
        }

        $probabilitas = [];

        foreach (self::LABEL as $kelas) {
            $probabilitas[$kelas] = round((float) ($item['probabilitas'][$kelas] ?? 0), 4);
        }

        return [
            'status_proses' => 'ok',
            'label' => $label,
            'confidence' => round((float) $confidence, 4),
            'probabilitas' => $probabilitas,
            'model_version' => isset($data['model_version']) ? mb_substr((string) $data['model_version'], 0, 50) : null,
            'inference_ms' => isset($item['inference_ms']) ? (int) $item['inference_ms'] : null,
            'rekomendasi' => self::REKOMENDASI[$label],
        ];
    }

    /**
     * Ringkasan yang aman dikirim ke pemohon (web dan Android).
     *
     * @param  array<string, mixed>|null  $analisis
     * @return array<string, mixed>|null
     */
    public static function ringkas(?array $analisis): ?array
    {
        if ($analisis === null) {
            return null;
        }

        $ok = ($analisis['status_proses'] ?? '') === 'ok';

        return [
            'diperiksa' => $ok,
            'label' => $ok ? $analisis['label'] : null,
            'confidence' => $ok ? $analisis['confidence'] : null,
            'layak' => $ok && $analisis['label'] === 'good',
            'pesan' => $ok
                ? $analisis['rekomendasi']
                : 'Pemeriksaan otomatis tidak tersedia. Dokumen tetap dapat dikirim dan akan diperiksa petugas.',
        ];
    }

    /** @return array<string, mixed> */
    private function gagal(string $status): array
    {
        return [
            'status_proses' => $status,
            'label' => null,
            'confidence' => null,
            'probabilitas' => null,
            'model_version' => null,
            'inference_ms' => null,
            'rekomendasi' => null,
        ];
    }
}