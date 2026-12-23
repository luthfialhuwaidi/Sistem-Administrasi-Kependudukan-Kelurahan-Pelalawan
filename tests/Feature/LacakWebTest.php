<?php

namespace Tests\Feature;

use App\Enums\StatusPengajuan;
use App\Models\CatatanPerbaikan;
use App\Models\Pengajuan;
use App\Services\AksesService;
use App\Services\DokumenService;
use App\Services\StatusService;
use Database\Seeders\JenisSuratSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\MembuatDataUji;
use Tests\TestCase;

class LacakWebTest extends TestCase
{
    use RefreshDatabase;
    use MembuatDataUji;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(JenisSuratSeeder::class);
        Storage::fake('dokumen');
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

    private function masuk(Pengajuan $p, string $kode)
    {
        return $this->post(route('lacak.cek'), ['nomor' => $p->nomor_pengajuan, 'kode' => $kode]);
    }

    private function mintaPerbaikan(Pengajuan $p): void
    {
        $petugas = $this->buatPetugas();
        $status = app(StatusService::class);
        $status->ubah($p, StatusPengajuan::DalamPemeriksaan, $petugas);
        $status->ubah($p, StatusPengajuan::PerluPerbaikan, $petugas, 'Foto KTP buram.');
    }

    private function token($syarat): string
    {
        return app(DokumenService::class)
            ->simpanSementara($syarat, UploadedFile::fake()->image('dok.jpg', 600, 400))['token'];
    }

    public function test_form_lacak_tampil(): void
    {
        $this->get(route('lacak.form'))->assertOk()->assertSee('Lacak Pengajuan');
    }

    public function test_kredensial_benar_menampilkan_status_tanpa_data_sensitif(): void
    {
        [$p, $kode] = $this->pengajuanDenganKode();

        $this->masuk($p, $kode)->assertRedirect(route('lacak.hasil'));

        $this->get(route('lacak.hasil'))
            ->assertOk()
            ->assertSee($p->nomor_pengajuan)
            ->assertSee('Diajukan')
            ->assertDontSee('1471010101010001')
            ->assertDontSee('1471010101010002')
            ->assertDontSee('Kirim Perbaikan');
    }

    public function test_hasil_tanpa_sesi_dialihkan_ke_form(): void
    {
        $this->get(route('lacak.hasil'))->assertRedirect(route('lacak.form'));
    }

    public function test_kode_salah_ditolak_dengan_pesan_umum(): void
    {
        [$p] = $this->pengajuanDenganKode();

        $this->masuk($p, 'SALAH-SALAH-0000')->assertSessionHasErrors('umum');
        $this->get(route('lacak.hasil'))->assertRedirect(route('lacak.form'));
    }

    public function test_terkunci_setelah_lima_kali_salah_dan_kode_benar_pun_ditolak(): void
    {
        [$p, $kode] = $this->pengajuanDenganKode();

        for ($i = 0; $i < 5; $i++) {
            $this->masuk($p, 'SALAH-SALAH-0000');
        }

        $this->masuk($p, $kode)->assertSessionHasErrors('umum');
        $this->get(route('lacak.hasil'))->assertRedirect(route('lacak.form'));
    }

    public function test_status_perlu_perbaikan_menampilkan_catatan_dan_form_ganti_dokumen(): void
    {
        [$p, $kode] = $this->pengajuanDenganKode();
        $this->mintaPerbaikan($p);

        $this->masuk($p, $kode);

        $this->get(route('lacak.hasil'))
            ->assertOk()
            ->assertSee('Foto KTP buram.')
            ->assertSee('Belum dipenuhi')
            ->assertSee('Kirim Perbaikan');
    }

    public function test_pemohon_mengganti_dokumen_lalu_status_menjadi_diperbaiki(): void
    {
        [$p, $kode] = $this->pengajuanDenganKode();
        $syarat = $p->jenisSurat->persyaratan->first();
        app(DokumenService::class)->lampirkan($p, $syarat, $this->token($syarat));
        $this->mintaPerbaikan($p);

        $this->masuk($p, $kode);

        $this->post(route('lacak.perbaiki'), ['dokumen_token' => [$syarat->id => $this->token($syarat)]])
            ->assertRedirect(route('lacak.hasil'))
            ->assertSessionHas('sukses');

        $p->refresh();
        $this->assertSame(StatusPengajuan::Diperbaiki, $p->status);
        $this->assertSame(2, $p->dokumen()->count());
        $this->assertSame(1, $p->dokumenAktif()->count());
        $this->assertTrue(CatatanPerbaikan::where('pengajuan_id', $p->id)->firstOrFail()->sudah_dipenuhi);
    }

    public function test_perbaikan_tanpa_dokumen_ditolak(): void
    {
        [$p, $kode] = $this->pengajuanDenganKode();
        $syarat = $p->jenisSurat->persyaratan->first();
        $this->mintaPerbaikan($p);

        $this->masuk($p, $kode);

        $this->post(route('lacak.perbaiki'), ['dokumen_token' => [$syarat->id => '']])
            ->assertSessionHasErrors('umum');

        $this->assertSame(StatusPengajuan::PerluPerbaikan, $p->fresh()->status);
    }

    public function test_perbaikan_ditolak_server_jika_status_bukan_perlu_perbaikan(): void
    {
        [$p, $kode] = $this->pengajuanDenganKode(); // status "diajukan"
        $syarat = $p->jenisSurat->persyaratan->first();

        $this->masuk($p, $kode);

        $this->post(route('lacak.perbaiki'), ['dokumen_token' => [$syarat->id => $this->token($syarat)]])
            ->assertSessionHasErrors('umum');

        $this->assertSame(StatusPengajuan::Diajukan, $p->fresh()->status);
        $this->assertSame(0, $p->dokumen()->count());
    }

    public function test_keluar_menghapus_akses(): void
    {
        [$p, $kode] = $this->pengajuanDenganKode();
        $this->masuk($p, $kode);

        $this->post(route('lacak.keluar'))->assertRedirect(route('lacak.form'));
        $this->get(route('lacak.hasil'))->assertRedirect(route('lacak.form'));
    }
}