<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dokumen_pengajuan', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pengajuan_id')->constrained('pengajuan')->restrictOnDelete();
            $table->foreignId('persyaratan_id')->constrained('persyaratan_surat')->restrictOnDelete();

            $table->string('path');
            $table->string('nama_asli');
            $table->string('mime', 100);
            $table->unsignedInteger('ukuran');
            $table->char('hash_sha256', 64);

            $table->unsignedTinyInteger('versi')->default(1);
            $table->boolean('aktif')->default(true);

            // Kolom generated: bernilai 1 hanya jika aktif, selain itu NULL.
            // MySQL mengizinkan banyak NULL pada unique index, sehingga
            // hanya SATU dokumen aktif per (pengajuan, persyaratan).
            $table->tinyInteger('aktif_key')->nullable()
                ->storedAs('CASE WHEN aktif = 1 THEN 1 ELSE NULL END');

            $table->timestamps();

            $table->unique(['pengajuan_id', 'persyaratan_id', 'aktif_key'], 'dokumen_satu_aktif_unik');
            $table->unique(['pengajuan_id', 'persyaratan_id', 'versi'], 'dokumen_versi_unik');
            $table->index('hash_sha256');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dokumen_pengajuan');
    }
};