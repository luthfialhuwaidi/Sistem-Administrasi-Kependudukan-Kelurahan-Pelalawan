<?php

namespace Tests\Feature;

use App\Enums\StatusPengajuan;
use App\Models\DokumenPengajuan;
use App\Models\HistoriStatus;
use App\Models\JenisSurat;
use App\Models\PersyaratanSurat;
use App\Models\Pengajuan;
use Database\Seeders\JenisSuratSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use LogicException;
use Tests\TestCase;

class SkemaDatabaseTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(JenisSuratSeeder::class);
    }

    private function buatPengajuan(string $nomor = 'SIAP-202612-UJI001'): Pengajuan
    {
        $pengajuan = new Pengajuan();
        $pengajuan->forceFill([
            'nomor_pengajuan' => $nomor,
            'kode_akses_hash' => Hash::make('KODE-UJI-0000'),
            'jenis_surat_id' => JenisSurat::query()->firstOrFail()->id,
            'status' => StatusPengajuan::Diajukan,
            'nama_lengkap' => 'Warga Uji Coba',
            'nik' => '1471010101010001',   // data palsu untuk uji
            'no_kk' => '1471010101010002', // data palsu untuk uji
            'no_hp' => '081200000000',
            'alamat_ktp' => 'Jl. Contoh No. 1',
            'tujuan' => 'Uji coba',
            'persetujuan_data_at' => now(),
            'diajukan_at' => now(),
        ])->save();

        return $pengajuan;
    }

    private function buatDokumen(Pengajuan $p, int $persyaratanId, int $versi, bool $aktif): DokumenPengajuan
    {
        return DokumenPengajuan::create([
            'pengajuan_id' => $p->id,
            'persyaratan_id' => $persyaratanId,
            'path' => "uji/dokumen-{$versi}.jpg",
            'nama_asli' => 'ktp.jpg',
            'mime' => 'image/jpeg',
            'ukuran' => 1024,
            'hash_sha256' => str_repeat('a', 64),
            'versi' => $versi,
            'aktif' => $aktif,
        ]);
    }

    public function test_seeder_membuat_6_jenis_surat_bertanda_perlu_konfirmasi(): void
    {
        $this->assertSame(6, JenisSurat::count());
        $this->assertSame(0, JenisSurat::where('perlu_konfirmasi', false)->count());
        $this->assertSame(0, PersyaratanSurat::where('perlu_konfirmasi', false)->count());
        $this->assertGreaterThan(0, PersyaratanSurat::count());
    }

    public function test_seeder_aman_dijalankan_ulang(): void
    {
        $jumlah = PersyaratanSurat::count();

        $this->seed(JenisSuratSeeder::class);

        $this->assertSame(6, JenisSurat::count());
        $this->assertSame($jumlah, PersyaratanSurat::count());
    }

    public function test_transisi_status_dan_status_akhir(): void
    {
        $this->assertTrue(StatusPengajuan::Diajukan->bolehKe(StatusPengajuan::DalamPemeriksaan));
        $this->assertFalse(StatusPengajuan::Diajukan->bolehKe(StatusPengajuan::Selesai));
        $this->assertFalse(StatusPengajuan::PerluPerbaikan->bolehKe(StatusPengajuan::Disetujui));
        $this->assertTrue(StatusPengajuan::Ditolak->isFinal());
        $this->assertTrue(StatusPengajuan::Selesai->isFinal());
        $this->assertFalse(StatusPengajuan::Disetujui->isFinal());
    }

    public function test_nik_dan_no_kk_tersimpan_terenkripsi(): void
    {
        $p = $this->buatPengajuan();

        $mentah = DB::table('pengajuan')->where('id', $p->id)->value('nik');

        $this->assertNotSame('1471010101010001', $mentah);
        $this->assertSame('1471010101010001', $p->fresh()->nik);
    }

    public function test_relasi_pengajuan_berfungsi(): void
    {
        $p = $this->buatPengajuan();

        $this->assertInstanceOf(JenisSurat::class, $p->jenisSurat);
        $this->assertGreaterThan(0, $p->jenisSurat->persyaratan()->count());
        $this->assertSame(StatusPengajuan::Diajukan, $p->fresh()->status);
    }

    public function test_satu_persyaratan_tidak_boleh_punya_dua_dokumen_aktif(): void
    {
        $p = $this->buatPengajuan();
        $persyaratanId = $p->jenisSurat->persyaratan()->firstOrFail()->id;

        $this->buatDokumen($p, $persyaratanId, 1, true);

        $this->expectException(QueryException::class);
        $this->buatDokumen($p, $persyaratanId, 2, true);
    }

    public function test_dokumen_diganti_dengan_menonaktifkan_versi_lama(): void
    {
        $p = $this->buatPengajuan();
        $persyaratanId = $p->jenisSurat->persyaratan()->firstOrFail()->id;

        $lama = $this->buatDokumen($p, $persyaratanId, 1, true);
        $lama->update(['aktif' => false]);
        $this->buatDokumen($p, $persyaratanId, 2, true);

        $this->assertSame(2, $p->dokumen()->count());
        $this->assertSame(1, $p->dokumenAktif()->count());
    }

    public function test_histori_status_tidak_bisa_diubah(): void
    {
        $p = $this->buatPengajuan();
        $h = HistoriStatus::create([
            'pengajuan_id' => $p->id,
            'dari_status' => null,
            'ke_status' => StatusPengajuan::Diajukan,
            'catatan' => 'Pengajuan masuk',
        ]);

        $this->expectException(LogicException::class);
        $h->update(['catatan' => 'diubah']);
    }

    public function test_histori_status_tidak_bisa_dihapus(): void
    {
        $p = $this->buatPengajuan();
        $h = HistoriStatus::create([
            'pengajuan_id' => $p->id,
            'dari_status' => null,
            'ke_status' => StatusPengajuan::Diajukan,
        ]);

        $this->expectException(LogicException::class);
        $h->delete();
    }

    public function test_jenis_surat_yang_dipakai_tidak_bisa_dihapus_permanen(): void
    {
        $p = $this->buatPengajuan();

        $this->expectException(QueryException::class);
        $p->jenisSurat->forceDelete();
    }
}
