<?php

beforeEach(fn () => dataAwal());

it('menolak cron tanpa token yang benar', function () {
    $this->postJson('/api/cron/tagihan')->assertUnauthorized();
    $this->withToken('salah')->postJson('/api/cron/tagihan')->assertUnauthorized();
});

it('menjalankan tugas cron dengan token', function (string $tugas) {
    $this->withToken('rahasia-cron-untuk-tes-123456')->postJson('/api/cron/'.$tugas)
        ->assertOk()->assertJsonPath('tugas', $tugas)->assertJsonMissingPath('hasil.rincian');
})->with(['tagihan', 'pengingat', 'pembersihan']);

it('menolak tugas cron yang tidak dikenal', function () {
    $this->withToken('rahasia-cron-untuk-tes-123456')->postJson('/api/cron/hapus-semua')->assertNotFound();
});
