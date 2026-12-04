<?php

use App\Support\Format;
use App\Support\NomorWa;
use App\Support\TemplatePesan;

it('memformat rupiah tanpa desimal', function () {
    expect(Format::rupiah(1250000))->toBe('Rp1.250.000')
        ->and(Format::rupiah(0))->toBe('Rp0');
});

it('menyamarkan data pribadi', function () {
    expect(Format::samarkanHp('6281234567890'))->toBe('0812 •••• 7890')
        ->and(Format::samarkanNik('3171000000000001'))->toBe('************0001')
        ->and(Format::samarkanEmail('rizki.abang@gmail.com'))->toBe('riz•••••@gmail.com')
        ->and(Format::samarkanIp('114.79.10.12'))->toBe('114.79.•••.12')
        ->and(Format::samarkanHp(null))->toBe('-');
});

it('mengenali jenis perangkat dari user agent', function () {
    expect(Format::perangkat('Mozilla/5.0 (Linux; Android 14; Pixel 8) Mobile Safari/537.36'))->toBe('HP Android')
        ->and(Format::perangkat('Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X)'))->toBe('iPhone')
        ->and(Format::perangkat('Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/140'))->toBe('Laptop');
});

it('menormalkan dan memvalidasi nomor WhatsApp', function () {
    expect(NomorWa::normalisasi('0812-3456-7890'))->toBe('6281234567890')
        ->and(NomorWa::normalisasi('+62 812 3456 7890'))->toBe('6281234567890')
        ->and(NomorWa::valid('0812345'))->toBeFalse()
        ->and(NomorWa::valid('081234567890'))->toBeTrue()
        ->and(NomorWa::tautan('081234567890', 'Halo Budi'))->toBe('https://wa.me/6281234567890?text=Halo%20Budi');
});

it('menolak variabel template yang tidak dikenal', function () {
    expect(TemplatePesan::variabelTakDikenal('Halo {nama}, {kamar} {nik} {saldo}'))->toBe(['nik', 'saldo'])
        ->and(TemplatePesan::render('Halo {nama} di {kamar}', ['nama' => 'Budi', 'kamar' => 'A3']))->toBe('Halo Budi di A3');
});
