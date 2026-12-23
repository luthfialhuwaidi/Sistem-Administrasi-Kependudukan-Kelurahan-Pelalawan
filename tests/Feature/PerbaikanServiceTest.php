<?php

namespace Tests\Feature;

use App\Enums\StatusPengajuan;
use App\Exceptions\DokumenException;
use App\Exceptions\PengajuanException;
use App\Models\CatatanPerbaikan;
use App\Models\Pengajuan;
use App\Models\PersyaratanSurat;
use App\Services\DokumenService;
use App\Services\PerbaikanService;
use App\Services\StatusService;
use Database\Seeders\JenisSuratSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\MembuatDataUji;
use Tests\TestCase;

class PerbaikanServiceTest extends TestCase
{
    use RefreshDatabase;
    use MembuatDataUji;

    private DokumenService $dokumen;
    private PerbaikanService $layanan;
    private StatusService $status;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(JenisSuratSeeder::class);
        Storage::fake('dokumen');

        $this->dokumen = app(DokumenService::class);
        $this->layanan = app(PerbaikanService::class);
        $this->status = app(StatusService::class);
    }

    private function token(PersyaratanSurat $syarat): string
    {
        return $this->dokumen->simpanSementara($syarat, UploadedFile::fake()->image('dok.jpg', 600, 400))['token'];
    }

    /** Pengajuan dengan semua dokumen terunggah, lalu diminta perbaikan oleh petugas. */
    private function pengajuanMintaPerbaikan(): Pengajuan
    {
        $p = $this->buatPengajuan();

        foreach ($p->jenisSurat->persyaratan as $syarat) {
            $this->dokumen->lampirkan($p, $syarat, $this->token($syarat));
        }

        $petugas = $this->buatPetugas();
        $this->status->ubah($p, StatusPengajuan::DalamPemeriksaan, $petugas);
        $this->status->ubah($p, StatusPengajuan::PerluPerbaikan, $petugas, 'Foto KTP buram.');

        return $p->refresh();
    }

    public function test_perbaikan_membuat_versi_baru_menandai_catatan_dan_mengubah_status(): void
    {
        $p = $this->pengajuanMintaPerbaikan();
        $ktp = $p->jenisSurat->persyaratan->first();
        $lama = $p->dokumenAktif()->where('persyaratan_id', $ktp->id)->firstOrFail();

        $this->layanan->kirim($p, [$ktp->id => $this->token($ktp)]);

        $p->refresh();
        $baru = $p->dokumenAktif()->where('persyaratan_id', $ktp->id)->firstOrFail();

        $this->assertSame(StatusPengajuan::Diperbaiki, $p->status);
        $this->assertSame(2, $baru->versi);
        $this->assertFalse($lama->fresh()->aktif);
        Storage::disk('dokumen')->assertExists($lama->path); // versi lama tetap tersimpan
        $this->assertTrue(CatatanPerbaikan::where('pengajuan_id', $p->id)->firstOrFail()->sudah_dipenuhi);

        $terakhir = $p->histori()->get()->last();
        $this->assertSame(StatusPengajuan::Diperbaiki, $terakhir->ke_status);
        $this->assertNull($terakhir->user_id);
        Storage::disk('dokumen')->assertDirectoryEmpty('tmp');
    }

    public function test_perbaikan_tanpa_dokumen_ditolak(): void
    {
        $p = $this->pengajuanMintaPerbaikan();

        $this->expectException(PengajuanException::class);
        $this->layanan->kirim($p, []);
    }

    public function test_perbaikan_ditolak_jika_status_bukan_perlu_perbaikan(): void
    {
        $p = $this->buatPengajuan(); // status "diajukan"
        $ktp = $p->jenisSurat->persyaratan->first();

        $this->expectException(PengajuanException::class);
        $this->layanan->kirim($p, [$ktp->id => $this->token($ktp)]);
    }

    public function test_kegagalan_di_tengah_membatalkan_semuanya_dan_membersihkan_berkas(): void
    {
        $p = $this->pengajuanMintaPerbaikan();
        [$ktp, $kk] = [$p->jenisSurat->persyaratan[0], $p->jenisSurat->persyaratan[1]];

        $jumlahDokumen = $p->dokumen()->count();
        $jumlahBerkas = count(Storage::disk('dokumen')->allFiles('pengajuan'));

        try {
            $this->layanan->kirim($p, [$ktp->id => $this->token($ktp), $kk->id => 'token-rusak']);
            $this->fail('Seharusnya gagal.');
        } catch (DokumenException) {
        }

        $this->assertSame(StatusPengajuan::PerluPerbaikan, $p->fresh()->status);
        $this->assertSame($jumlahDokumen, $p->dokumen()->count());
        $this->assertCount($jumlahBerkas, Storage::disk('dokumen')->allFiles('pengajuan'));
    }
}