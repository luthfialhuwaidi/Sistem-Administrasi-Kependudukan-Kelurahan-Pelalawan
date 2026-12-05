<?php

namespace Tests\Feature;

use App\Enums\StatusPengajuan;
use App\Exceptions\StatusException;
use App\Models\AuditLog;
use App\Models\HistoriStatus;
use App\Models\Pengajuan;
use App\Models\User;
use App\Services\StatusService;
use Database\Seeders\JenisSuratSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MembuatDataUji;
use Tests\TestCase;
use App\Models\CatatanPerbaikan;

class StatusServiceTest extends TestCase
{
    use RefreshDatabase;
    use MembuatDataUji;

    private StatusService $layanan;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(JenisSuratSeeder::class);
        $this->layanan = app(StatusService::class);
    }

    public function test_alur_lengkap_yang_sah_tercatat_di_histori_dan_audit(): void
    {
        $p = $this->buatPengajuan();
        $petugas = $this->buatPetugas();

        $this->layanan->ubah($p, StatusPengajuan::DalamPemeriksaan, $petugas);
        $this->layanan->ubah($p, StatusPengajuan::PerluPerbaikan, $petugas, 'KTP kurang jelas.');
        $this->layanan->ubah($p, StatusPengajuan::Diperbaiki);              // oleh pemohon
        $this->layanan->ubah($p, StatusPengajuan::DalamPemeriksaan, $petugas);
        $this->layanan->ubah($p, StatusPengajuan::Disetujui, $petugas);
        $this->layanan->ubah($p, StatusPengajuan::Selesai, $petugas);

        $p->refresh();

        $this->assertSame(StatusPengajuan::Selesai, $p->status);
        $this->assertNotNull($p->selesai_at);
        $this->assertEquals($petugas->id, $p->ditangani_oleh);
        $this->assertSame(6, $p->histori()->count());
        $this->assertSame(6, AuditLog::where('aksi', 'status.ubah')->count());

        $pertama = $p->histori()->first();
        $this->assertSame(StatusPengajuan::Diajukan, $pertama->dari_status);
        $this->assertSame(StatusPengajuan::DalamPemeriksaan, $pertama->ke_status);
        $this->assertEquals($petugas->id, $pertama->user_id);
    }

    public function test_transisi_tidak_valid_ditolak_dan_tidak_menulis_apa_pun(): void
    {
        $p = $this->buatPengajuan();
        $petugas = $this->buatPetugas();

        try {
            $this->layanan->ubah($p, StatusPengajuan::Selesai, $petugas);
            $this->fail('Seharusnya ditolak.');
        } catch (StatusException) {
        }

        $this->assertSame(StatusPengajuan::Diajukan, $p->fresh()->status);
        $this->assertSame(0, HistoriStatus::count());
        $this->assertSame(0, AuditLog::count());
    }

    public function test_ditolak_dan_selesai_adalah_status_akhir(): void
    {
        $petugas = $this->buatPetugas();

        $ditolak = $this->buatPengajuan(['status' => StatusPengajuan::DalamPemeriksaan]);
        $this->layanan->ubah($ditolak, StatusPengajuan::Ditolak, $petugas, 'Berkas tidak sesuai.');
        $this->assertNotNull($ditolak->fresh()->selesai_at);

        $selesai = $this->buatPengajuan(['status' => StatusPengajuan::Disetujui]);
        $this->layanan->ubah($selesai, StatusPengajuan::Selesai, $petugas);

        foreach ([$ditolak, $selesai] as $akhir) {
            foreach (StatusPengajuan::cases() as $tujuan) {
                try {
                    $this->layanan->ubah($akhir, $tujuan, $petugas, 'coba');
                    $this->fail('Status akhir tidak boleh berubah.');
                } catch (StatusException) {
                }
            }
        }
    }

    public function test_catatan_wajib_untuk_perlu_perbaikan_dan_ditolak(): void
    {
        $petugas = $this->buatPetugas();
        $p = $this->buatPengajuan(['status' => StatusPengajuan::DalamPemeriksaan]);

        foreach ([StatusPengajuan::PerluPerbaikan, StatusPengajuan::Ditolak] as $tujuan) {
            foreach ([null, '', '   '] as $catatan) {
                try {
                    $this->layanan->ubah($p, $tujuan, $petugas, $catatan);
                    $this->fail('Catatan seharusnya wajib.');
                } catch (StatusException) {
                }
            }
        }

        $this->assertSame(StatusPengajuan::DalamPemeriksaan, $p->fresh()->status);
    }

    public function test_petugas_wajib_kecuali_untuk_diperbaiki(): void
    {
        $p = $this->buatPengajuan();

        $this->expectException(StatusException::class);
        $this->layanan->ubah($p, StatusPengajuan::DalamPemeriksaan);
    }

    public function test_kegagalan_di_tengah_transaksi_membatalkan_semuanya(): void
    {
        $p = $this->buatPengajuan(['status' => StatusPengajuan::DalamPemeriksaan]);

        $petugasPalsu = new User();
        $petugasPalsu->id = 999999; // tidak ada di database -> FK histori gagal

        try {
            $this->layanan->ubah($p, StatusPengajuan::Disetujui, $petugasPalsu);
            $this->fail('Seharusnya gagal.');
        } catch (QueryException) {
        }

        $this->assertSame(StatusPengajuan::DalamPemeriksaan, $p->fresh()->status);
        $this->assertSame(0, HistoriStatus::count());
        $this->assertSame(0, AuditLog::count());
    }

    public function test_status_basi_di_memori_tidak_dipakai(): void
    {
        $petugas = $this->buatPetugas();
        $asli = $this->buatPengajuan();
        $basi = Pengajuan::findOrFail($asli->id); // salinan kedua, masih "diajukan"

        $this->layanan->ubah($asli, StatusPengajuan::DalamPemeriksaan, $petugas);

        // Salinan basi mencoba transisi yang sama: ditolak karena status asli sudah berubah.
        $this->expectException(StatusException::class);
        $this->layanan->ubah($basi, StatusPengajuan::DalamPemeriksaan, $petugas);
    }

    public function test_catat_pengajuan_baru_hanya_bisa_sekali(): void
    {
        $p = $this->buatPengajuan();

        $this->layanan->catatPengajuanBaru($p);

        $histori = HistoriStatus::where('pengajuan_id', $p->id)->firstOrFail();
        $this->assertNull($histori->dari_status);
        $this->assertSame(StatusPengajuan::Diajukan, $histori->ke_status);
        $this->assertSame(1, AuditLog::where('aksi', 'pengajuan.dibuat')->count());

        $this->expectException(StatusException::class);
        $this->layanan->catatPengajuanBaru($p);
    }

        public function test_minta_perbaikan_membuat_catatan_dan_diperbaiki_menandainya_terpenuhi(): void
    {
        $petugas = $this->buatPetugas();
        $p = $this->buatPengajuan(['status' => StatusPengajuan::DalamPemeriksaan]);

        $this->layanan->ubah($p, StatusPengajuan::PerluPerbaikan, $petugas, 'KTP kurang jelas.');

        $catatan = CatatanPerbaikan::where('pengajuan_id', $p->id)->firstOrFail();
        $this->assertSame('KTP kurang jelas.', $catatan->isi);
        $this->assertFalse($catatan->sudah_dipenuhi);
        $this->assertEquals($petugas->id, $catatan->user_id);

        $this->layanan->ubah($p, StatusPengajuan::Diperbaiki);

        $this->assertTrue($catatan->fresh()->sudah_dipenuhi);
        $this->assertNotNull($catatan->fresh()->dipenuhi_at);
    }
}