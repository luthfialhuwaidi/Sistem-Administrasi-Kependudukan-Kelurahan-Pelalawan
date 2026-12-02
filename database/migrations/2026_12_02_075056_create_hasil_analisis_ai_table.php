<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hasil_analisis_ai', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dokumen_pengajuan_id')->constrained('dokumen_pengajuan')->cascadeOnDelete();

            // ok | gagal | timeout  (gagal/timeout = "belum diperiksa")
            $table->string('status_proses', 20);

            // good | blurry | cropped | low_light | glare
            $table->string('label', 30)->nullable();
            $table->decimal('confidence', 5, 4)->nullable();
            $table->json('probabilitas')->nullable();
            $table->string('model_version', 50)->nullable();
            $table->unsignedInteger('inference_ms')->nullable();
            $table->string('rekomendasi')->nullable();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hasil_analisis_ai');
    }
};