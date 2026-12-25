<?php

beforeEach(function () {
    config(['app.url' => 'https://depan.test', 'hilwa.kunci_depan' => 'rahasia-depan']);
});

it('melayani langsung bila kunci depan kosong', function () {
    config(['hilwa.kunci_depan' => null]);

    $this->get('http://backend.test/login')->assertOk();
});

it('mengalihkan akses langsung ke backend ke alamat depan', function () {
    $this->get('http://backend.test/login?x=1')->assertRedirect('https://depan.test/login?x=1');
});

it('menolak kunci depan yang salah', function () {
    $this->withHeader('X-Hilwa-Depan', 'salah')->get('http://backend.test/login')->assertRedirect('https://depan.test/login');
});

it('melayani permintaan dari proxy depan dengan host alamat depan', function () {
    $isi = $this->withHeader('X-Hilwa-Depan', 'rahasia-depan')->get('http://backend.test/login')->assertOk()->getContent();

    expect($isi)->toContain('action="https://depan.test/login"');
});

it('selalu menjawab pemeriksaan kesehatan', function () {
    $this->get('http://backend.test/up')->assertOk();
});
