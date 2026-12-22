<?php

namespace Tests\Feature;

use App\Services\CnnService;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class CnnServiceTest extends TestCase
{
    private function keluaran(string $label = 'blurry', float $confidence = 0.93): string
    {
        return json_encode([
            'ok' => true,
            'model_version' => 'v1',
            'hasil' => [[
                'ok' => true,
                'label' => $label,
                'confidence' => $confidence,
                'probabilitas' => ['good' => 0.02, 'blurry' => 0.93, 'cropped' => 0.02, 'low_light' => 0.02, 'glare' => 0.01],
                'inference_ms' => 12,
            ]],
        ]);
    }

    public function test_fitur_dimatikan_menghasilkan_null(): void
    {
        config(['siap.cnn.aktif' => false]);

        $this->assertNull(app(CnnService::class)->analisis('apa-saja.jpg'));
    }

    public function test_keluaran_valid_dipetakan_ke_kolom_hasil_analisis(): void
    {
        $hasil = app(CnnService::class)->dariKeluaran($this->keluaran());

        $this->assertSame('ok', $hasil['status_proses']);
        $this->assertSame('blurry', $hasil['label']);
        $this->assertSame(0.93, $hasil['confidence']);
        $this->assertSame('v1', $hasil['model_version']);
        $this->assertSame(12, $hasil['inference_ms']);
        $this->assertStringContainsString('buram', $hasil['rekomendasi']);
        $this->assertCount(5, $hasil['probabilitas']);
    }

    public function test_keluaran_rusak_atau_tidak_sesuai_kontrak_menjadi_gagal(): void
    {
        $kasus = [
            '',
            'bukan json',
            '{"ok":false,"error":"x"}',
            '{"ok":true,"hasil":[]}',
            '{"ok":true,"hasil":[{"ok":false,"error":"gambar tidak dapat dibaca"}]}',
            '{"ok":true,"hasil":[{"ok":true,"label":"palsu","confidence":0.9}]}',
            '{"ok":true,"hasil":[{"ok":true,"label":"good","confidence":7}]}',
        ];

        foreach ($kasus as $json) {
            $hasil = app(CnnService::class)->dariKeluaran($json);

            $this->assertSame('gagal', $hasil['status_proses'], "Seharusnya gagal untuk: {$json}");
            $this->assertNull($hasil['label']);
        }
    }

    public function test_ringkasan_hanya_menandai_good_sebagai_layak(): void
    {
        $service = app(CnnService::class);

        $good = CnnService::ringkas($service->dariKeluaran($this->keluaran('good', 0.99)));
        $buram = CnnService::ringkas($service->dariKeluaran($this->keluaran('blurry')));
        $gagal = CnnService::ringkas($service->dariKeluaran('rusak'));

        $this->assertTrue($good['layak']);
        $this->assertFalse($buram['layak']);
        $this->assertTrue($buram['diperiksa']);
        $this->assertFalse($gagal['layak']);
        $this->assertFalse($gagal['diperiksa']);
        $this->assertStringContainsString('tetap dapat dikirim', $gagal['pesan']);
        $this->assertNull(CnnService::ringkas(null));
    }

    public function test_python_yang_tidak_ditemukan_menjadi_gagal_bukan_error(): void
    {
        config(['siap.cnn.aktif' => true, 'siap.cnn.python' => 'C:/tidak/ada/python.exe']);

        $this->assertSame('gagal', app(CnnService::class)->analisis('apa-saja.jpg')['status_proses']);
    }

    public function test_integrasi_nyata_php_memanggil_predict_py(): void
    {
        config(['siap.cnn.aktif' => true]);

        $python = (string) config('siap.cnn.python');
        $model = base_path('ai/models/labels.json');

        if (! is_file($python) || ! is_file($model)) {
            $this->markTestSkipped('Python venv atau model belum tersedia di komputer ini.');
        }

        $gambar = UploadedFile::fake()->image('uji.jpg', 400, 300);
        $path = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'siap-uji-' . uniqid() . '.jpg';
        copy($gambar->getRealPath(), $path);

        try {
            $hasil = app(CnnService::class)->analisis($path);
        } finally {
            @unlink($path);
        }

        $this->assertSame('ok', $hasil['status_proses']);
        $this->assertContains($hasil['label'], CnnService::LABEL);
        $this->assertGreaterThanOrEqual(0.0, $hasil['confidence']);
        $this->assertLessThanOrEqual(1.0, $hasil['confidence']);
    }
}