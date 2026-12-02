<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Pengajuan;
use App\Services\AksesService;
use Database\Seeders\JenisSuratSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\Concerns\MembuatDataUji;
use Tests\TestCase;

class AksesServiceTest extends TestCase
{
    use RefreshDatabase;
    use MembuatDataUji;

    private AksesService $layanan;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(JenisSuratSeeder::class);
        $this->layanan = app(AksesService::class);
    }

    /** @return array{0: Pengajuan, 1: string} pengajuan + kode asli */
    private function pengajuanDenganKode(): array
    {
        $k = $this->layanan->buatKredensial();
        $p = $this->buatPengajuan(['nomor_pengajuan' => $k['nomor'], 'kode_akses_hash' => $k['hash']]);

        return [$p, $k['kode']];
    }

    public function test_kode_akses_berformat_benar_dan_tanpa_karakter_ambigu(): void
    {
        $kode = $this->layanan->buatKodeAkses();

        $this->assertSame(14, strlen($kode));
        $this->assertMatchesRegularExpression('/^[A-HJ-NP-Z2-9]{4}(-[A-HJ-NP-Z2-9]{4}){2}$/', $kode);
        $this->assertNotSame($kode, $this->layanan->buatKodeAkses());
    }

    public function test_nomor_pengajuan_berformat_benar(): void
    {
        $nomor = $this->layanan->buatNomorPengajuan();

        $this->assertMatchesRegularExpression('/^SIAP-\d{6}-[A-HJ-NP-Z2-9]{6}$/', $nomor);
        $this->assertStringContainsString(now()->format('Ym'), $nomor);
    }

    public function test_kode_akses_tidak_tersimpan_plaintext(): void
    {
        [$p, $kode] = $this->pengajuanDenganKode();

        $tersimpan = DB::table('pengajuan')->where('id', $p->id)->value('kode_akses_hash');

        $this->assertNotSame($kode, $tersimpan);
        $this->assertStringNotContainsString(str_replace('-', '', $kode), $tersimpan);
        $this->assertTrue(Hash::check($this->layanan->normalisasi($kode), $tersimpan));
    }

    public function test_verifikasi_berhasil_walau_huruf_kecil_dan_tanpa_tanda_hubung(): void
    {
        [$p, $kode] = $this->pengajuanDenganKode();

        $hasil = $this->layanan->verifikasi(
            strtolower($p->nomor_pengajuan),
            strtolower(str_replace('-', ' ', $kode))
        );

        $this->assertTrue($hasil->isBerhasil());
        $this->assertSame($p->id, $hasil->pengajuan->id);
    }

    public function test_nomor_tidak_dikenal_menghasilkan_gagal_biasa(): void
    {
        $hasil = $this->layanan->verifikasi('SIAP-202612-TIDADA', 'AAAA-BBBB-CCCC');

        $this->assertSame('gagal', $hasil->hasil);
        $this->assertNull($hasil->pengajuan);
    }

    public function test_gagal_menambah_hitungan_dan_berhasil_mereset(): void
    {
        [$p, $kode] = $this->pengajuanDenganKode();

        $this->layanan->verifikasi($p->nomor_pengajuan, 'SALAH-SALAH-0000');
        $this->layanan->verifikasi($p->nomor_pengajuan, 'SALAH-SALAH-0000');
        $this->assertSame(2, $p->fresh()->akses_gagal);

        $this->assertTrue($this->layanan->verifikasi($p->nomor_pengajuan, $kode)->isBerhasil());
        $this->assertSame(0, $p->fresh()->akses_gagal);
    }

    public function test_terkunci_setelah_lima_kali_salah_dan_kode_benar_pun_ditolak(): void
    {
        [$p, $kode] = $this->pengajuanDenganKode();

        for ($i = 1; $i <= 4; $i++) {
            $this->assertSame('gagal', $this->layanan->verifikasi($p->nomor_pengajuan, 'SALAH-SALAH-0000')->hasil);
        }

        $this->assertTrue($this->layanan->verifikasi($p->nomor_pengajuan, 'SALAH-SALAH-0000')->isTerkunci());

        // Saat terkunci, kode yang BENAR pun tidak diterima.
        $this->assertTrue($this->layanan->verifikasi($p->nomor_pengajuan, $kode)->isTerkunci());
        $this->assertSame(1, AuditLog::where('aksi', 'akses.terkunci')->count());
    }

    public function test_setelah_masa_kunci_habis_akses_bisa_lagi(): void
    {
        [$p, $kode] = $this->pengajuanDenganKode();

        for ($i = 1; $i <= 5; $i++) {
            $this->layanan->verifikasi($p->nomor_pengajuan, 'SALAH-SALAH-0000');
        }

        $this->travel(16)->minutes();

        $this->assertTrue($this->layanan->verifikasi($p->nomor_pengajuan, $kode)->isBerhasil());
        $this->assertNull($p->fresh()->terkunci_sampai);
    }

    public function test_terbitkan_ulang_mengganti_kode_dan_dicatat_di_audit(): void
    {
        [$p, $kodeLama] = $this->pengajuanDenganKode();
        $petugas = $this->buatPetugas();

        $kodeBaru = $this->layanan->terbitkanUlang($p, $petugas);

        $this->assertTrue($this->layanan->verifikasi($p->nomor_pengajuan, $kodeBaru)->isBerhasil());
        $this->assertSame('gagal', $this->layanan->verifikasi($p->nomor_pengajuan, $kodeLama)->hasil);
        $this->assertSame(1, AuditLog::where('aksi', 'akses.kode_diterbitkan_ulang')->count());
    }
}