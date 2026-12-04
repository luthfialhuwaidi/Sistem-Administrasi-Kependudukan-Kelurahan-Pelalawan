<?php

namespace Tests\Feature;

use App\Models\JenisSurat;
use App\Models\Pengajuan;
use App\Services\AksesService;
use Database\Seeders\JenisSuratSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class HalamanPublikTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(JenisSuratSeeder::class);
        Storage::fake('dokumen');
    }

    private function jenis(string $slug = 'surat-keterangan-domisili'): JenisSurat
    {
        return JenisSurat::where('slug', $slug)->firstOrFail();
    }

    /** @return array<int, string> */
    private function unggahSemua(JenisSurat $jenis): array
    {
        $token = [];

        foreach ($jenis->persyaratan as $p) {
            $token[$p->id] = $this->post(
                route('pengajuan.unggah', $jenis->slug),
                ['persyaratan_id' => $p->id, 'berkas' => UploadedFile::fake()->image('dok.jpg', 600, 400)],
                ['Accept' => 'application/json'],
            )->assertOk()->json('token');
        }

        return $token;
    }

    private function dataValid(array $token): array
    {
        return [
            'nama_lengkap' => 'Budi Santoso',
            'nik' => '1471010101010001',
            'no_kk' => '1471010101010002',
            'no_hp' => '0812-3456-7890',
            'alamat_ktp' => 'Jl. Contoh No. 1 RT 01 RW 02',
            'tujuan' => 'Melamar pekerjaan',
            'persetujuan' => '1',
            'dokumen_token' => $token,
        ];
    }

    public function test_beranda_menampilkan_layanan(): void
    {
        $this->get('/')->assertOk()->assertSee('Surat Keterangan Domisili');
    }

    public function test_daftar_layanan_hanya_menampilkan_yang_aktif(): void
    {
        $this->jenis('surat-pengantar-nikah')->update(['aktif' => false]);

        $this->get(route('layanan.index'))
            ->assertOk()
            ->assertSee('Surat Keterangan Domisili')
            ->assertDontSee('Surat Pengantar Nikah');
    }

    public function test_detail_layanan_menampilkan_persyaratan(): void
    {
        $this->get(route('layanan.show', 'surat-keterangan-domisili'))
            ->assertOk()
            ->assertSee('Foto/scan KTP')
            ->assertSee('Surat pengantar RT/RW');
    }

    public function test_layanan_nonaktif_atau_tidak_ada_menghasilkan_404(): void
    {
        $this->jenis('surat-pengantar-nikah')->update(['aktif' => false]);

        $this->get(route('layanan.show', 'surat-pengantar-nikah'))->assertNotFound();
        $this->get(route('pengajuan.create', 'surat-pengantar-nikah'))->assertNotFound();
        $this->get(route('layanan.show', 'tidak-ada'))->assertNotFound();
    }

    public function test_form_menampilkan_field_tambahan_dan_dokumen(): void
    {
        $this->get(route('pengajuan.create', 'surat-keterangan-usaha'))
            ->assertOk()
            ->assertSee('Nama Usaha')
            ->assertSee('Foto tempat usaha')
            ->assertSee('name="_token"', false);
    }

    public function test_unggah_berhasil_mengembalikan_token(): void
    {
        $jenis = $this->jenis();

        $this->post(
            route('pengajuan.unggah', $jenis->slug),
            ['persyaratan_id' => $jenis->persyaratan->first()->id, 'berkas' => UploadedFile::fake()->image('ktp.jpg')],
            ['Accept' => 'application/json'],
        )->assertOk()->assertJsonStructure(['token', 'nama_asli', 'ukuran', 'mime']);
    }

    public function test_unggah_menolak_berkas_terlarang(): void
    {
        $jenis = $this->jenis();

        $this->post(
            route('pengajuan.unggah', $jenis->slug),
            ['persyaratan_id' => $jenis->persyaratan->first()->id, 'berkas' => UploadedFile::fake()->create('x.php', 5)],
            ['Accept' => 'application/json'],
        )->assertStatus(422)->assertJsonStructure(['message']);

        Storage::disk('dokumen')->assertDirectoryEmpty('tmp');
    }

    public function test_unggah_menolak_persyaratan_milik_layanan_lain(): void
    {
        $lain = $this->jenis('surat-pengantar-skck')->persyaratan->first();

        $this->post(
            route('pengajuan.unggah', 'surat-keterangan-domisili'),
            ['persyaratan_id' => $lain->id, 'berkas' => UploadedFile::fake()->image('ktp.jpg')],
            ['Accept' => 'application/json'],
        )->assertStatus(422);
    }

    public function test_alur_lengkap_pengajuan_dan_halaman_sukses(): void
    {
        $jenis = $this->jenis();
        $token = $this->unggahSemua($jenis);

        $this->post(route('pengajuan.store', $jenis->slug), $this->dataValid($token))
            ->assertRedirect(route('pengajuan.berhasil'));

        $this->assertSame(1, Pengajuan::count());
        $pengajuan = Pengajuan::firstOrFail();
        $this->assertSame('081234567890', $pengajuan->no_hp); // dinormalkan
        $this->assertSame(3, $pengajuan->dokumenAktif()->count());

        $this->get(route('pengajuan.berhasil'))
            ->assertOk()
            ->assertSee($pengajuan->nomor_pengajuan)
            ->assertDontSee('1471010101010001');

        // Kode yang disimpan dalam sesi benar-benar bisa dipakai untuk verifikasi.
        $tersimpan = session('pengajuan_berhasil');

        $this->assertIsArray($tersimpan);
        $this->assertArrayHasKey('nomor', $tersimpan);
        $this->assertArrayHasKey('kode', $tersimpan);

        $this->assertTrue(
            app(AksesService::class)
                ->verifikasi($tersimpan['nomor'], $tersimpan['kode'])
                ->isBerhasil()
        );
    }

    public function test_halaman_sukses_tanpa_sesi_dialihkan_ke_beranda(): void
    {
        $this->get(route('pengajuan.berhasil'))->assertRedirect(route('beranda'));
    }

    public function test_kode_di_halaman_sukses_kedaluwarsa_setelah_10_menit(): void
    {
        $jenis = $this->jenis();
        $this->post(route('pengajuan.store', $jenis->slug), $this->dataValid($this->unggahSemua($jenis)));

        $this->travel(11)->minutes();

        $this->get(route('pengajuan.berhasil'))->assertRedirect(route('beranda'));
    }

    public function test_validasi_menolak_nik_salah_dan_dokumen_wajib_kosong(): void
    {
        $jenis = $this->jenis();
        $idPertama = $jenis->persyaratan->first()->id;

        $this->post(route('pengajuan.store', $jenis->slug), [
            'nama_lengkap' => 'Budi',
            'nik' => '123',
            'no_hp' => 'abc',
        ])->assertSessionHasErrors(['nik', 'no_kk', 'no_hp', 'persetujuan', "dokumen_token.{$idPertama}"]);

        $this->assertSame(0, Pengajuan::count());
    }

    public function test_persetujuan_data_wajib(): void
    {
        $jenis = $this->jenis();
        $data = $this->dataValid($this->unggahSemua($jenis));
        unset($data['persetujuan']);

        $this->post(route('pengajuan.store', $jenis->slug), $data)->assertSessionHasErrors('persetujuan');
        $this->assertSame(0, Pengajuan::count());
    }

    public function test_field_tambahan_wajib_diisi(): void
    {
        $this->post(route('pengajuan.store', 'surat-keterangan-usaha'), [])
            ->assertSessionHasErrors(['data_tambahan.nama_usaha', 'data_tambahan.jenis_usaha', 'data_tambahan.alamat_usaha']);
    }

    public function test_pengiriman_pengajuan_dibatasi_per_menit(): void
    {
        $url = route('pengajuan.store', 'surat-keterangan-domisili');

        for ($i = 0; $i < 5; $i++) {
            $this->post($url, [])->assertSessionHasErrors();
        }

        $this->post($url, [])->assertStatus(429);
    }
}
