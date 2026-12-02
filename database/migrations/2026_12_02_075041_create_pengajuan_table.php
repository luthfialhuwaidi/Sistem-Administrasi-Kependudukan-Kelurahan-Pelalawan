<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pengajuan', function (Blueprint $table) {
            $table->id();

            // Identitas & akses tanpa login
            $table->string('nomor_pengajuan')->unique();
            $table->string('kode_akses_hash');
            $table->unsignedTinyInteger('akses_gagal')->default(0);
            $table->dateTime('terkunci_sampai')->nullable();

            // Layanan & status
            $table->foreignId('jenis_surat_id')->constrained('jenis_surat')->restrictOnDelete();
            $table->string('status', 30)->default('diajukan');

            // Data pemohon (NIK & No. KK terenkripsi -> kolom text)
            $table->string('nama_lengkap');
            $table->text('nik');
            $table->text('no_kk');
            $table->string('no_hp', 20);
            $table->text('alamat_ktp');
            $table->text('alamat_domisili')->nullable();

            // Isi pengajuan
            $table->string('tujuan');
            $table->text('keterangan')->nullable();
            $table->json('data_tambahan')->nullable();
            $table->dateTime('persetujuan_data_at');

            // Penanganan
            $table->foreignId('ditangani_oleh')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('diajukan_at');
            $table->dateTime('selesai_at')->nullable();

            $table->timestamps();
            $table->softDeletes();

            $table->index('status');
            $table->index(['jenis_surat_id', 'status']);
            $table->index('diajukan_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pengajuan');
    }
};