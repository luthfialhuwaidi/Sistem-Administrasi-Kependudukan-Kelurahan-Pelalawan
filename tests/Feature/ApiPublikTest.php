<?php

namespace Tests\Feature;

use App\Enums\StatusPengajuan;
use App\Models\JenisSurat;
use App\Models\Pengajuan;
use App\Services\AksesService;
use App\Services\StatusService;
use Database\Seeders\JenisSuratSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\MembuatDataUji;
use Tests\TestCase;

class ApiPublikTest extends TestCase
{
    use RefreshDatabase;
    use MembuatDataUji;

    private const SLUG = 'surat-keterangan-domisili';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(JenisSuratSeeder::class);
        Storage::fake('dokumen');
    }

    /** @return array<int, string> */
    private function unggahSemua(): array
    {
        $jenis = JenisSurat::where('slug', self::SLUG)->firstOrFail();
        $token = [];

        foreach ($jenis->persyaratan as $p) {
            $token[$p->id] = $this->post(
                '/api/v1/layanan/' . self::SLUG . '/unggah',
                ['persyaratan_id' => $p->id, 'berkas' => UploadedFile::fake()->image('dok.jpg', 600, 400)],
                ['Accept' => 'application/json'],
            )->assertOk()->json('token');
        }

        return $token;
    }

    /** @return array{0: Pengajuan, 1: string} pengajuan + kode asli */
    private function pengajuanDenganKode(array $override = []): array
    {
        $k = app(AksesService::class)->buatKredensial();
        $p = $this->buatPengajuan(array_merge(
            ['nomor_pengajuan' => $k['nomor'], 'kode_akses_hash' => $k['hash']],
            $override,
        ));

        return [$p, $k['kode']];
    }

    public function test_daftar_layanan_aktif(): void
    {
        $this->getJson('/api/v1/layanan')
            ->assertOk()
            ->assertJsonCount(6, 'data')
            ->assertJsonFragment(['slug' => self::SLUG]);
    }

    public function test_detail_layanan_memuat_persyaratan(): void
    {
        $this->getJson('/api/v1/layanan/' . self::SLUG)
            ->assertOk()
            ->assertJsonPath('data.slug', self::SLUG)
            ->assertJsonCount(3, 'data.persyaratan');
    }

    public function test_layanan_tidak_ada_menghasilkan_404_json(): void
    {
        $this->getJson('/api/v1/layanan/tidak-ada')->assertNotFound();
    }

    public function test_kesalahan_validasi_selalu_json_walau_tanpa_header_accept(): void
    {
        $this->post('/api/v1/layanan/' . self::SLUG . '/pengajuan', [])
            ->assertStatus(422)
            ->assertJsonStructure(['message', 'errors']);
    }

    public function test_alur_lengkap_ajukan_lalu_lacak(): void
    {
        $token = $this->unggahSemua();

        $balasan = $this->postJson('/api/v1/layanan/' . self::SLUG . '/pengajuan', [
            'nama_lengkap' => 'Budi Santoso',
            'nik' => '1471010101010001',
            'no_kk' => '1471010101010002',
            'no_hp' => '081234567890',
            'alamat_ktp' => 'Jl. Contoh No. 1 RT 01 RW 02',
            'tujuan' => 'Melamar pekerjaan',
            'persetujuan' => true,
            'dokumen_token' => $token,
        ])->assertCreated()->assertJsonStructure(['nomor_pengajuan', 'kode_akses', 'status']);

        $this->assertSame(1, Pengajuan::count());

        $lacak = $this->postJson('/api/v1/lacak', [
            'nomor' => $balasan->json('nomor_pengajuan'),
            'kode' => $balasan->json('kode_akses'),
        ])->assertOk()
            ->assertJsonPath('status', 'diajukan')
            ->assertJsonPath('status_label', 'Diajukan')
            ->assertJsonCount(1, 'riwayat');

        // Tidak boleh ada data sensitif di balasan pelacakan.
        $isi = $lacak->getContent();
        $this->assertStringNotContainsString('1471010101010001', $isi);
        $this->assertStringNotContainsString('1471010101010002', $isi);
        $this->assertStringNotContainsString('kode_akses_hash', $isi);
        $this->assertStringNotContainsString('Budi Santoso', $isi);
    }

    public function test_pengajuan_gagal_jika_dokumen_wajib_tidak_diunggah(): void
    {
        $this->postJson('/api/v1/layanan/' . self::SLUG . '/pengajuan', [
            'nama_lengkap' => 'Budi Santoso',
            'nik' => '1471010101010001',
            'no_kk' => '1471010101010002',
            'no_hp' => '081234567890',
            'alamat_ktp' => 'Jl. Contoh No. 1 RT 01 RW 02',
            'tujuan' => 'Melamar pekerjaan',
            'persetujuan' => true,
        ])->assertStatus(422)->assertJsonStructure(['errors']);

        $this->assertSame(0, Pengajuan::count());
    }

    public function test_lacak_dengan_kode_salah_ditolak_401(): void
    {
        [$p] = $this->pengajuanDenganKode();

        $this->postJson('/api/v1/lacak', ['nomor' => $p->nomor_pengajuan, 'kode' => 'SALAH-SALAH-0000'])
            ->assertUnauthorized();

        $this->postJson('/api/v1/lacak', ['nomor' => 'SIAP-202612-TIDADA', 'kode' => 'SALAH-SALAH-0000'])
            ->assertUnauthorized();
    }

    public function test_lacak_terkunci_setelah_lima_kali_salah(): void
    {
        [$p, $kode] = $this->pengajuanDenganKode();

        for ($i = 0; $i < 4; $i++) {
            $this->postJson('/api/v1/lacak', ['nomor' => $p->nomor_pengajuan, 'kode' => 'SALAH-SALAH-0000'])
                ->assertUnauthorized();
        }

        $this->postJson('/api/v1/lacak', ['nomor' => $p->nomor_pengajuan, 'kode' => 'SALAH-SALAH-0000'])
            ->assertStatus(429);

        // Kode yang benar pun ditolak selama terkunci.
        $this->postJson('/api/v1/lacak', ['nomor' => $p->nomor_pengajuan, 'kode' => $kode])
            ->assertStatus(429);
    }

    public function test_lacak_menampilkan_catatan_perbaikan(): void
    {
        [$p, $kode] = $this->pengajuanDenganKode(['status' => StatusPengajuan::DalamPemeriksaan]);

        app(StatusService::class)->ubah($p, StatusPengajuan::PerluPerbaikan, $this->buatPetugas(), 'Foto KTP buram.');

        $this->postJson('/api/v1/lacak', ['nomor' => $p->nomor_pengajuan, 'kode' => $kode])
            ->assertOk()
            ->assertJsonPath('status', 'perlu_perbaikan')
            ->assertJsonPath('butuh_perbaikan', true)
            ->assertJsonPath('catatan_perbaikan.0.isi', 'Foto KTP buram.')
            ->assertJsonPath('catatan_perbaikan.0.sudah_dipenuhi', false);
    }
}