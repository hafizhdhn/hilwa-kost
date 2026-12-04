<?php

// Penyesuaian istilah: "Tambah" dan "Simpan" lebih akrab daripada "Buat".
return [
    'title' => 'Tambah :label',
    'breadcrumb' => 'Tambah',
    'form' => [
        'actions' => [
            'create' => ['label' => 'Simpan'],
            'create_another' => ['label' => 'Simpan dan tambah lagi'],
        ],
    ],
    'notifications' => [
        'created' => ['title' => 'Tersimpan'],
    ],
];
