<?php

return [
    // Kunci HMAC untuk blind index NIK (SEC-08). Wajib diisi di produksi, terpisah dari APP_KEY.
    'kunci_blind_index' => env('BLIND_INDEX_KEY', env('APP_KEY')),

    // Penyimpanan berkas terenkripsi (SEC-07): r2 (Cloudflare R2, disarankan) atau database (cadangan demo).
    'file_vault_driver' => env('FILE_VAULT_DRIVER', 'database'),
    'file_vault_disk' => env('FILE_VAULT_DISK', 'r2'),

    // BR-32: maks. 4 MB per berkas, sisi terpanjang foto 2.000 px.
    'maks_berkas_kb' => 4096,
    'sisi_foto_px' => 2000,
    'mime_diizinkan' => ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'],

    // Tautan berkas bertanda tangan berlaku 5 menit (SEC-07, FR-15).
    'masa_tautan_menit' => 5,

    // FR-25: endpoint cron dilindungi CRON_SECRET.
    'cron_secret' => env('CRON_SECRET'),

    // Kunci bersama dengan proxy depan (header X-Hilwa-Depan). Kosong = backend boleh diakses langsung.
    'kunci_depan' => env('HILWA_KUNCI_DEPAN'),

    // Pembuatan tagihan berikutnya sekian hari sebelum jatuh tempo.
    'buat_tagihan_hari_sebelum' => [
        'bulanan' => 35,
        'tahunan' => 70,
    ],

    // FR-03, SEC-05.
    'ingat_perangkat_hari' => 30,
    'kunci_login_menit' => 15,
    'maks_gagal_login' => 5,

    // Mode demo: tampilkan akun demo di halaman masuk.
    'demo' => (bool) env('HILWA_DEMO', false),
];
