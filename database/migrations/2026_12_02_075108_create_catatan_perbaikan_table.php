<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('catatan_perbaikan', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pengajuan_id')->constrained('pengajuan')->restrictOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('persyaratan_id')->nullable()->constrained('persyaratan_surat')->restrictOnDelete();
            $table->text('isi');
            $table->boolean('sudah_dipenuhi')->default(false);
            $table->dateTime('dipenuhi_at')->nullable();
            $table->timestamps();

            $table->index(['pengajuan_id', 'sudah_dipenuhi']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('catatan_perbaikan');
    }
};