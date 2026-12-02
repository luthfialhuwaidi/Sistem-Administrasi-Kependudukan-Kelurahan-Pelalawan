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

];