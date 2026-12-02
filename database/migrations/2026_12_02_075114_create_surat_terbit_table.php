<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('surat_terbit', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pengajuan_id')->unique()->constrained('pengajuan')->restrictOnDelete();
            $table->string('nomor_surat')->nullable();
            $table->date('tanggal_terbit');
            $table->string('file_path')->nullable();
            $table->boolean('boleh_diunduh')->default(false);
            $table->foreignId('diunggah_oleh')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index('nomor_surat');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('surat_terbit');
    }
};