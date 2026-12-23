<?php

namespace Tests\Feature;

use App\Enums\StatusPengajuan;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\PesanPemohon;
use App\Services\StatusService;
use Database\Seeders\JenisSuratSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MembuatDataUji;
use Tests\TestCase;

class PesanPemohonTest extends TestCase
{
    use RefreshDatabase;
    use MembuatDataUji;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(JenisSuratSeeder::class);
    }

    public function test_nomor_wa_dinormalkan_ke_format_internasional(): void
    {
        $pesan = app(PesanPemohon::class);

        foreach (['081234567890', '+62 812-3456-7890', '6281234567890', '81234567890'] as $hp) {
            $this->assertSame('6281234567890', $pesan->nomorWa($hp), $hp);
        }

        foreach ([null, '', '123', 'abc'] as $hp) {
            $this->assertNull($pesan->nomorWa($hp), (string) $hp);
        }
    }

    public function test_pesan_perbaikan_memuat_catatan_dan_tautan_tanpa_data_rahasia(): void
    {
        config(['siap.pesan.url_publik' => 'http://192.168.1.25:8000']);

        $p = $this->buatPengajuan(['status' => StatusPengajuan::DalamPemeriksaan]);
        app(StatusService::class)->ubah($p, StatusPengajuan::PerluPerbaikan, $this->buatPetugas(), 'Foto KTP buram.');

        $teks = app(PesanPemohon::class)->teks($p->fresh());

        $this->assertStringContainsString('Foto KTP buram.', $teks);
        $this->assertStringContainsString($p->nomor_pengajuan, $teks);
        $this->assertStringContainsString('http://192.168.1.25:8000/lacak', $teks);
        $this->assertStringNotContainsString('1471010101010001', $teks);
        $this->assertStringNotContainsString($p->kode_akses_hash, $teks);
    }

    public function test_status_awal_tidak_menghasilkan_pesan(): void
    {
        $p = $this->buatPengajuan();

        $this->assertNull(app(PesanPemohon::class)->teks($p));
        $this->assertNull(app(PesanPemohon::class)->tautanWa($p));
    }

    public function test_tautan_wa_menuju_nomor_pemohon(): void
    {
        $p = $this->buatPengajuan(['status' => StatusPengajuan::Disetujui]);

        $tautan = app(PesanPemohon::class)->tautanWa($p);

        $this->assertStringStartsWith('https://wa.me/6281200000000?text=', $tautan);
    }

    public function test_tamu_ditolak_membuka_tautan_wa(): void
    {
        $p = $this->buatPengajuan(['status' => StatusPengajuan::Disetujui]);

        $this->get(route('petugas.pengajuan.wa', $p))->assertForbidden();
    }

    public function test_petugas_nonaktif_ditolak_membuka_tautan_wa(): void
    {
        $p = $this->buatPengajuan(['status' => StatusPengajuan::Disetujui]);
        $nonaktif = User::factory()->create(['is_active' => false]);

        $this->actingAs($nonaktif)->get(route('petugas.pengajuan.wa', $p))->assertForbidden();
    }

    public function test_petugas_aktif_diarahkan_ke_whatsapp_dan_tercatat_di_audit(): void
    {
        $petugas = $this->buatPetugas();
        $p = $this->buatPengajuan(['status' => StatusPengajuan::Disetujui]);

        $this->actingAs($petugas)
            ->get(route('petugas.pengajuan.wa', $p))
            ->assertRedirectContains('https://wa.me/6281200000000');

        $this->assertSame(
            1,
            AuditLog::where('aksi', 'pesan.wa_disiapkan')->where('user_id', $petugas->id)->count()
        );
    }

    public function test_status_tanpa_pesan_menghasilkan_404(): void
    {
        $p = $this->buatPengajuan(); // status "diajukan"

        $this->actingAs($this->buatPetugas())->get(route('petugas.pengajuan.wa', $p))->assertNotFound();
    }
}