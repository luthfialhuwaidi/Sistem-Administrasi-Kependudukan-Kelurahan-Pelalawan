<?php

namespace Tests\Feature;

use App\Enums\StatusPengajuan;
use App\Filament\Resources\Pengajuans\Pages\ViewPengajuan;
use App\Filament\Resources\Pengajuans\PengajuanResource;
use App\Models\AuditLog;
use App\Models\CatatanPerbaikan;
use App\Models\DokumenPengajuan;
use App\Models\Pengajuan;
use App\Models\User;
use Database\Seeders\JenisSuratSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Concerns\MembuatDataUji;
use Tests\TestCase;

class PanelAdminPengajuanTest extends TestCase
{
    use RefreshDatabase;
    use MembuatDataUji;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(JenisSuratSeeder::class);
        Storage::fake('dokumen');
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    private function buatDokumen(Pengajuan $p): DokumenPengajuan
    {
        $syarat = $p->jenisSurat->persyaratan()->firstOrFail();
        $gambar = UploadedFile::fake()->image('x.jpg', 100, 80);
        $isi = file_get_contents($gambar->getRealPath());
        $path = "pengajuan/{$p->id}/uji.jpg";

        Storage::disk('dokumen')->put($path, $isi);

        return DokumenPengajuan::create([
            'pengajuan_id' => $p->id,
            'persyaratan_id' => $syarat->id,
            'path' => $path,
            'nama_asli' => 'ktp-asli.jpg',
            'mime' => 'image/jpeg',
            'ukuran' => strlen($isi),
            'hash_sha256' => hash('sha256', $isi),
            'versi' => 1,
            'aktif' => true,
        ]);
    }

    public function test_tamu_tidak_bisa_membuka_panel_pengajuan(): void
    {
        $this->get(PengajuanResource::getUrl('index'))->assertRedirect();
    }

    public function test_petugas_nonaktif_ditolak_masuk_panel(): void
    {
        $nonaktif = User::factory()->create(['is_active' => false]);

        $this->actingAs($nonaktif)->get(PengajuanResource::getUrl('index'))->assertForbidden();
    }

    public function test_petugas_aktif_melihat_daftar_pengajuan(): void
    {
        $p = $this->buatPengajuan(['nama_lengkap' => 'Siti Aminah']);

        $this->actingAs($this->buatPetugas())
            ->get(PengajuanResource::getUrl('index'))
            ->assertOk()
            ->assertSee($p->nomor_pengajuan)
            ->assertSee('Siti Aminah');
    }

    public function test_detail_menyamarkan_nik_dan_no_kk(): void
    {
        $p = $this->buatPengajuan();
        $this->buatDokumen($p);

        $this->actingAs($this->buatPetugas())
            ->get(PengajuanResource::getUrl('view', ['record' => $p]))
            ->assertOk()
            ->assertSee('Warga Uji Coba')
            ->assertSee('1471********0001')
            ->assertDontSee('1471010101010001')
            ->assertDontSee('1471010101010002')
            ->assertSee('ktp-asli.jpg');
    }

    public function test_unduh_dokumen_ditolak_untuk_tamu(): void
    {
        $dokumen = $this->buatDokumen($this->buatPengajuan());

        $this->get(route('petugas.dokumen.unduh', $dokumen))->assertForbidden();
    }

    public function test_unduh_dokumen_ditolak_untuk_petugas_nonaktif(): void
    {
        $dokumen = $this->buatDokumen($this->buatPengajuan());
        $nonaktif = User::factory()->create(['is_active' => false]);

        $this->actingAs($nonaktif)->get(route('petugas.dokumen.unduh', $dokumen))->assertForbidden();
    }

    public function test_petugas_aktif_bisa_membuka_dokumen_dan_tercatat_di_audit(): void
    {
        $petugas = $this->buatPetugas();
        $dokumen = $this->buatDokumen($this->buatPengajuan());

        $this->actingAs($petugas)
            ->get(route('petugas.dokumen.unduh', $dokumen))
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        $this->assertSame(1, AuditLog::where('aksi', 'dokumen.dilihat')->where('user_id', $petugas->id)->count());
    }

    public function test_dokumen_yang_filenya_hilang_menghasilkan_404(): void
    {
        $dokumen = $this->buatDokumen($this->buatPengajuan());
        Storage::disk('dokumen')->delete($dokumen->path);

        $this->actingAs($this->buatPetugas())
            ->get(route('petugas.dokumen.unduh', $dokumen))
            ->assertNotFound();
    }

    public function test_policy_hanya_mengizinkan_melihat(): void
    {
        $petugas = $this->buatPetugas();
        $p = $this->buatPengajuan();

        $this->assertTrue($petugas->can('viewAny', Pengajuan::class));
        $this->assertTrue($petugas->can('view', $p));
        $this->assertFalse($petugas->can('create', Pengajuan::class));
        $this->assertFalse($petugas->can('update', $p));
        $this->assertFalse($petugas->can('delete', $p));
        $this->assertFalse($petugas->can('forceDelete', $p));
    }

    public function test_aksi_mulai_periksa_mengubah_status_lewat_service(): void
    {
        $petugas = $this->buatPetugas();
        $p = $this->buatPengajuan();
        $this->actingAs($petugas);

        Livewire::test(ViewPengajuan::class, ['record' => $p->getRouteKey()])
            ->assertActionVisible('mulai_periksa')
            ->assertActionHidden('selesai')
            ->callAction('mulai_periksa')
            ->assertNotified();

        $this->assertSame(StatusPengajuan::DalamPemeriksaan, $p->fresh()->status);
        $this->assertEquals($petugas->id, $p->fresh()->ditangani_oleh);
        $this->assertSame(1, $p->histori()->count());
        $this->assertSame(1, AuditLog::where('aksi', 'status.ubah')->count());
    }

    public function test_minta_perbaikan_wajib_catatan_dan_membuat_catatan_perbaikan(): void
    {
        $petugas = $this->buatPetugas();
        $p = $this->buatPengajuan(['status' => StatusPengajuan::DalamPemeriksaan]);
        $this->actingAs($petugas);

        Livewire::test(ViewPengajuan::class, ['record' => $p->getRouteKey()])
            ->callAction('minta_perbaikan', data: ['catatan' => ''])
            ->assertHasActionErrors(['catatan' => 'required']);

        $this->assertSame(StatusPengajuan::DalamPemeriksaan, $p->fresh()->status);

        Livewire::test(ViewPengajuan::class, ['record' => $p->getRouteKey()])
            ->callAction('minta_perbaikan', data: ['catatan' => 'Foto KTP buram.'])
            ->assertNotified();

        $this->assertSame(StatusPengajuan::PerluPerbaikan, $p->fresh()->status);
        $this->assertSame('Foto KTP buram.', CatatanPerbaikan::where('pengajuan_id', $p->id)->firstOrFail()->isi);
    }

    public function test_status_akhir_tidak_menampilkan_aksi_perubahan(): void
    {
        $p = $this->buatPengajuan(['status' => StatusPengajuan::Selesai]);
        $this->actingAs($this->buatPetugas());

        Livewire::test(ViewPengajuan::class, ['record' => $p->getRouteKey()])
            ->assertActionHidden('mulai_periksa')
            ->assertActionHidden('minta_perbaikan')
            ->assertActionHidden('setujui')
            ->assertActionHidden('tolak')
            ->assertActionHidden('selesai');
    }

    public function test_menampilkan_identitas_tercatat_di_audit(): void
    {
        $petugas = $this->buatPetugas();
        $p = $this->buatPengajuan();
        $this->actingAs($petugas);

        Livewire::test(ViewPengajuan::class, ['record' => $p->getRouteKey()])
            ->callAction('tampilkan_identitas')
            ->assertNotified();

        $this->assertSame(1, AuditLog::where('aksi', 'pengajuan.identitas_dilihat')->where('user_id', $petugas->id)->count());
    }
}