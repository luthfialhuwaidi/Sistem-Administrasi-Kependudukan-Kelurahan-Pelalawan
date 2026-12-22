<?php

namespace Tests\Feature;

use App\Enums\StatusPengajuan;
use App\Exceptions\DokumenException;
use App\Models\DokumenPengajuan;
use App\Models\Pengajuan;
use App\Models\PersyaratanSurat;
use App\Services\DokumenService;
use Database\Seeders\JenisSuratSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\MembuatDataUji;
use Tests\TestCase;
use App\Services\CnnService;

class DokumenServiceTest extends TestCase
{
    use RefreshDatabase;
    use MembuatDataUji;

    private DokumenService $layanan;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(JenisSuratSeeder::class);
        Storage::fake('dokumen');
        $this->layanan = app(DokumenService::class);
    }

    private function persyaratan(Pengajuan $p, int $indeks = 0): PersyaratanSurat
    {
        return $p->jenisSurat->persyaratan()->get()[$indeks];
    }

    private function gambar(string $nama = 'ktp.jpg'): UploadedFile
    {
        return UploadedFile::fake()->image($nama, 600, 400);
    }

    private function token(PersyaratanSurat $syarat, ?UploadedFile $file = null): string
    {
        return $this->layanan->simpanSementara($syarat, $file ?? $this->gambar())['token'];
    }

    public function test_gambar_valid_disimpan_sementara_dengan_nama_acak(): void
    {
        $p = $this->buatPengajuan();

        $hasil = $this->layanan->simpanSementara($this->persyaratan($p), $this->gambar('ktp-asli.jpg'));

        $file = Storage::disk('dokumen')->allFiles('tmp');
        $this->assertCount(1, $file);
        $this->assertStringNotContainsString('ktp-asli', $file[0]);
        $this->assertStringEndsWith('.jpg', $file[0]);
        $this->assertSame(64, strlen($hasil['hash']));
        $this->assertNotEmpty($hasil['token']);
    }

    public function test_menolak_tipe_berkas_terlarang(): void
    {
        $p = $this->buatPengajuan();

        try {
            $this->layanan->simpanSementara($this->persyaratan($p), UploadedFile::fake()->create('virus.php', 10));
            $this->fail('Seharusnya ditolak.');
        } catch (DokumenException) {
        }

        Storage::disk('dokumen')->assertDirectoryEmpty('tmp');
    }

    public function test_menolak_berkas_yang_hanya_berpura_pura_gambar(): void
    {
        $p = $this->buatPengajuan();

        try {
            $this->layanan->simpanSementara(
                $this->persyaratan($p),
                UploadedFile::fake()->createWithContent('palsu.jpg', 'ini bukan gambar')
            );
            $this->fail('Seharusnya ditolak.');
        } catch (DokumenException) {
        }

        Storage::disk('dokumen')->assertDirectoryEmpty('tmp');
    }

    public function test_menolak_berkas_terlalu_besar(): void
    {
        $p = $this->buatPengajuan();

        $this->expectException(DokumenException::class);
        $this->layanan->simpanSementara($this->persyaratan($p), $this->gambar('besar.jpg')->size(6000));
    }

    public function test_lampirkan_memindahkan_file_dan_menyimpan_hasil_ai(): void
    {
        $p = $this->buatPengajuan();
        $syarat = $this->persyaratan($p);

        $dokumen = $this->layanan->lampirkan($p, $syarat, $this->token($syarat), [
            'status_proses' => 'ok',
            'label' => 'good',
            'confidence' => 0.9731,
            'probabilitas' => ['good' => 0.9731, 'blurry' => 0.01, 'cropped' => 0.006, 'low_light' => 0.006, 'glare' => 0.0049],
            'model_version' => 'uji',
            'inference_ms' => 120,
            'rekomendasi' => 'Dokumen layak diperiksa.',
        ]);

        $this->assertTrue($dokumen->aktif);
        $this->assertSame(1, $dokumen->versi);
        $this->assertStringStartsWith("pengajuan/{$p->id}/", $dokumen->path);
        Storage::disk('dokumen')->assertExists($dokumen->path);
        Storage::disk('dokumen')->assertDirectoryEmpty('tmp');
        $this->assertSame('good', $dokumen->hasilAnalisis()->firstOrFail()->label);
    }

    public function test_mengganti_dokumen_membuat_versi_baru_dan_menonaktifkan_yang_lama(): void
    {
        $p = $this->buatPengajuan();
        $syarat = $this->persyaratan($p);

        $lama = $this->layanan->lampirkan($p, $syarat, $this->token($syarat));
        $baru = $this->layanan->lampirkan($p, $syarat, $this->token($syarat, $this->gambar('ktp2.jpg')));

        $this->assertSame(2, $baru->versi);
        $this->assertFalse($lama->fresh()->aktif);
        $this->assertTrue($baru->aktif);
        $this->assertSame(1, $p->dokumenAktif()->count());
        $this->assertSame(2, $p->dokumen()->count());
        Storage::disk('dokumen')->assertExists($lama->path); // versi lama tetap tersimpan
    }

    public function test_token_hanya_bisa_dipakai_sekali(): void
    {
        $p = $this->buatPengajuan();
        $syarat = $this->persyaratan($p);
        $token = $this->token($syarat);

        $this->layanan->lampirkan($p, $syarat, $token);

        $this->expectException(DokumenException::class);
        $this->layanan->lampirkan($p, $syarat, $token);
    }

    public function test_token_untuk_persyaratan_lain_ditolak(): void
    {
        $p = $this->buatPengajuan();
        $token = $this->token($this->persyaratan($p, 0));

        $this->expectException(DokumenException::class);
        $this->layanan->lampirkan($p, $this->persyaratan($p, 1), $token);
    }

    public function test_status_yang_tidak_mengizinkan_menolak_dan_tidak_mengubah_apa_pun(): void
    {
        $p = $this->buatPengajuan(['status' => StatusPengajuan::Disetujui]);
        $syarat = $this->persyaratan($p);
        $token = $this->token($syarat);

        try {
            $this->layanan->lampirkan($p, $syarat, $token);
            $this->fail('Seharusnya ditolak.');
        } catch (DokumenException) {
        }

        $this->assertSame(0, DokumenPengajuan::count());
        $this->assertCount(1, Storage::disk('dokumen')->allFiles('tmp'));
    }

    public function test_token_kedaluwarsa_ditolak(): void
    {
        $p = $this->buatPengajuan();
        $syarat = $this->persyaratan($p);
        $token = $this->token($syarat);

        $this->travel(25)->hours();

        $this->expectException(DokumenException::class);
        $this->layanan->lampirkan($p, $syarat, $token);
    }

    public function test_token_rusak_ditolak(): void
    {
        $p = $this->buatPengajuan();

        $this->expectException(DokumenException::class);
        $this->layanan->lampirkan($p, $this->persyaratan($p), 'bukan-token');
    }

    public function test_daftar_persyaratan_wajib_yang_belum_terpenuhi(): void
    {
        $p = $this->buatPengajuan();

        $this->assertCount(3, $this->layanan->persyaratanWajibBelumTerpenuhi($p));

        $syarat = $this->persyaratan($p, 0);
        $this->layanan->lampirkan($p, $syarat, $this->token($syarat));

        $this->assertCount(2, $this->layanan->persyaratanWajibBelumTerpenuhi($p));
    }

    public function test_file_sementara_kedaluwarsa_dibersihkan(): void
    {
        $p = $this->buatPengajuan();
        $this->token($this->persyaratan($p));

        $this->assertSame(0, $this->layanan->bersihkanSementara());

        $this->travel(25)->hours();

        $this->assertSame(1, $this->layanan->bersihkanSementara());
        Storage::disk('dokumen')->assertDirectoryEmpty('tmp');
    }
        public function test_lampirkan_dapat_mempertahankan_file_sementara(): void
    {
        $p = $this->buatPengajuan();
        $syarat = $this->persyaratan($p);
        $token = $this->token($syarat);

        $this->layanan->lampirkan($p, $syarat, $token, null, false);

        $this->assertCount(1, Storage::disk('dokumen')->allFiles('tmp'));

        $this->layanan->hapusSementara($token);

        Storage::disk('dokumen')->assertDirectoryEmpty('tmp');
    }

    public function test_hapus_berkas_pengajuan_dan_hapus_sementara_dengan_token_rusak(): void
    {
        $p = $this->buatPengajuan();
        $syarat = $this->persyaratan($p);

        $dokumen = $this->layanan->lampirkan($p, $syarat, $this->token($syarat));
        Storage::disk('dokumen')->assertExists($dokumen->path);

        $this->layanan->hapusBerkasPengajuan($p->id);
        Storage::disk('dokumen')->assertMissing($dokumen->path);

        $this->layanan->hapusSementara('bukan-token'); // tidak boleh melempar error
        $this->assertTrue(true);
    }

        public function test_hasil_cnn_terbawa_token_dan_tersimpan_saat_dilampirkan(): void
    {
        $this->mock(CnnService::class, function ($mock): void {
            $mock->shouldReceive('analisis')->once()->andReturn([
                'status_proses' => 'ok',
                'label' => 'blurry',
                'confidence' => 0.91,
                'probabilitas' => ['good' => 0.05, 'blurry' => 0.91, 'cropped' => 0.01, 'low_light' => 0.02, 'glare' => 0.01],
                'model_version' => 'uji',
                'inference_ms' => 12,
                'rekomendasi' => 'Gambar terlalu buram.',
            ]);
        });

        $layanan = app(DokumenService::class);
        $p = $this->buatPengajuan();
        $syarat = $this->persyaratan($p); // KTP: perlu_cek_ai = true

        $hasil = $layanan->simpanSementara($syarat, $this->gambar());
        $this->assertSame('blurry', $hasil['analisis']['label']);

        $dokumen = $layanan->lampirkan($p, $syarat, $hasil['token']);

        $this->assertSame('blurry', $dokumen->hasilAnalisis()->firstOrFail()->label);
    }

    public function test_persyaratan_tanpa_cek_ai_tidak_dianalisis(): void
    {
        $this->mock(CnnService::class, function ($mock): void {
            $mock->shouldNotReceive('analisis');
        });

        $layanan = app(DokumenService::class);
        $pasFoto = PersyaratanSurat::where('nama', 'Pas foto')->firstOrFail();

        $hasil = $layanan->simpanSementara($pasFoto, $this->gambar('pas.jpg'));

        $this->assertNull($hasil['analisis']);
    }
}