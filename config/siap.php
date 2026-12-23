<?php

return [

    'akses' => [
        'prefix_nomor' => 'SIAP',
        // Tanpa karakter yang mudah tertukar: I, O, 0, 1
        'alfabet' => 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789',
        // Harus kelipatan 4 (ditampilkan per 4 karakter: XXXX-XXXX-XXXX)
        'panjang_kode' => 12,
        'maks_gagal' => 5,
        'durasi_kunci_menit' => 15,
    ],

    'cnn' => [
        'aktif' => env('SIAP_CNN_AKTIF', true),
        'python' => env('SIAP_CNN_PYTHON', base_path('ai/.venv/Scripts/python.exe')),
        'script' => env('SIAP_CNN_SCRIPT', base_path('ai/predict.py')),
        'timeout' => (int) env('SIAP_CNN_TIMEOUT', 30),
    ],

    'dokumen' => [
        'disk' => 'dokumen',
        'maks_kb' => 5120,
        // mime (dibaca dari ISI file) => ekstensi yang dipakai saat menyimpan
        'tipe_diizinkan' => [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'application/pdf' => 'pdf',
        ],
        'tmp_berlaku_jam' => 24,
    ],
        'pesan' => [
        // Alamat website yang bisa dibuka pemohon dari ponselnya (dipakai di tautan pesan WhatsApp).
        // Saat demo satu Wi-Fi, contoh: http://192.168.1.25:8000 . Kosong = pakai alamat saat ini.
        'url_publik' => env('SIAP_URL_PUBLIK'),
    ],

];