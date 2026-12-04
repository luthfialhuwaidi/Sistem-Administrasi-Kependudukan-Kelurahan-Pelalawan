<?php

namespace Tests\Feature;

use App\Exceptions\DokumenException;
use App\Exceptions\PengajuanException;
use App\Enums\StatusPengajuan;
use App\Models\AuditLog;
use App\Models\DokumenPengajuan;
use App\Models\JenisSurat;
use App\Models\Pengajuan;
use App\Services\AksesService;
use App\Services\DokumenService;
use App\Services\PengajuanService;
use Database\Seeders\JenisSuratSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PengajuanServiceTest extends TestCase
{
    use RefreshDatabase;

    private PengajuanService $layanan;
    private DokumenService $dokumen;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(JenisSuratSeeder::class);
        Storage::fake('dokumen');
        $this->layanan = app(PengajuanService::class);
        $this->dokumen = app(DokumenService::class);
    }

    private function jenis(): JenisSurat
    {
        return JenisSurat::where('slug', 'surat-keterangan-domisili')->firstOrFail();
    }

    /** @return array<int, string> token untuk semua persyaratan */
    private function tokenLengkap(JenisSurat $jenis): array
    {
        $token = [];

        foreach ($jenis->persyaratan as $p) {
            $token[$p->id] = $this->dokumen->simpanSementara($p, UploadedFile::fake()->image('dok.jpg'))['token'];
        }

        return $token;
    }

    private function dataPemohon(): array
    {
        return [
            'nama_lengkap' => 'Budi Santoso',
            'nik' => '1471010101010001',   // data palsu
            'no_kk' => '1471010101010002', // data palsu
            'no_hp' => '081234567890',
            'alamat_ktp' => 'Jl. Contoh No. 1 RT 01 RW 02',
            'tujuan' => 'Melamar pekerjaan',
        ];
    }

    public function test_pengajuan_dibuat_lengkap_dengan_dokumen_histori_dan_kode_yang_valid(): void
    {
        $jenis = $this->jenis();

        $hasil = $this->layanan->buat($jenis, $this->dataPemohon(), $this->tokenLengkap($jenis), '127.0.0.1');
        $p = $hasil['pengajuan']->fresh();

        $this->assertSame(StatusPengajuan::Diajukan, $p->status);
        $this->assertSame('Budi Santoso', $p->nama_lengkap);
        $this->assertNotNull($p->persetujuan_data_at);
        $this->assertSame(3, $p->dokumenAktif()->count());
        $this->assertSame(1, $p->histori()->count());
        $this->assertSame(1, AuditLog::where('aksi', 'pengajuan.dibuat')->count());
        $this->assertTrue(app(AksesService::class)->verifikasi($p->nomor_pengajuan, $hasil['kode'])->isBerhasil());
        Storage::disk('dokumen')->assertDirectoryEmpty('tmp');
    }

    public function test_dokumen_wajib_yang_kurang_membatalkan_pengajuan(): void
    {
        $jenis = $this->jenis();
        $token = $this->tokenLengkap($jenis);
        array_pop($token);

        try {
            $this->layanan->buat($jenis, $this->dataPemohon(), $token);
            $this->fail('Seharusnya ditolak.');
        } catch (PengajuanException) {
        }

        $this->assertSame(0, Pengajuan::count());
    }

    public function test_kegagalan_di_tengah_membatalkan_semuanya_dan_membersihkan_berkas(): void
    {
        $jenis = $this->jenis();
        $token = $this->tokenLengkap($jenis);
        $token[array_key_last($token)] = 'token-rusak';

        try {
            $this->layanan->buat($jenis, $this->dataPemohon(), $token);
            $this->fail('Seharusnya gagal.');
        } catch (DokumenException) {
        }

        $this->assertSame(0, Pengajuan::count());
        $this->assertSame(0, DokumenPengajuan::count());
        $this->assertSame(0, AuditLog::count());
        $this->assertCount(0, Storage::disk('dokumen')->allFiles('pengajuan'));
        // File sementara masih ada, jadi pemohon tidak perlu mengunggah ulang.
        $this->assertCount(3, Storage::disk('dokumen')->allFiles('tmp'));
    }

    public function test_layanan_nonaktif_ditolak(): void
    {
        $jenis = $this->jenis();
        $token = $this->tokenLengkap($jenis);
        $jenis->update(['aktif' => false]);

        $this->expectException(PengajuanException::class);
        $this->layanan->buat($jenis->fresh(), $this->dataPemohon(), $token);
    }

    public function test_persyaratan_dari_layanan_lain_ditolak(): void
    {
        $jenis = $this->jenis();
        $token = $this->tokenLengkap($jenis);
        $token[999999] = 'apa-saja';

        $this->expectException(PengajuanException::class);
        $this->layanan->buat($jenis, $this->dataPemohon(), $token);
    }

    public function test_status_awal_tidak_bisa_diisi_dari_data_masukan(): void
    {
        $jenis = $this->jenis();
        $data = $this->dataPemohon() + ['status' => 'selesai', 'nomor_pengajuan' => 'PALSU'];

        $hasil = $this->layanan->buat($jenis, $data, $this->tokenLengkap($jenis));

        $this->assertSame(StatusPengajuan::Diajukan, $hasil['pengajuan']->fresh()->status);
        $this->assertNotSame('PALSU', $hasil['pengajuan']->nomor_pengajuan);
    }
}