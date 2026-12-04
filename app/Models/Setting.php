<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class Setting extends Model
{
    public const CREATED_AT = null;

    protected $primaryKey = 'kunci';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $fillable = ['kunci', 'nilai'];

    protected function casts(): array
    {
        return ['nilai' => 'array'];
    }

    public const BAWAAN = [
        'nama_usaha' => 'Hilwa Kost',
        'alamat_usaha' => '',
        'kontak_usaha' => '',
        'email_usaha' => '',
        'logo_usaha' => null,
        'interval_telat_hari' => 3,
        'masa_simpan_tahun' => 2,
        'template_push' => 'Pengingat Hilwa Kost: {kamar} ({nama}) {jumlah}, jatuh tempo {jatuh_tempo} ({sisa_hari}).',
        'template_telat' => 'Belum bayar: {kamar} ({nama}) {jumlah}, telat {hari_telat} hari (jatuh tempo {jatuh_tempo}).',
        'template_wa' => 'Assalamualaikum {nama}, mengingatkan pembayaran {kamar} {usaha} sebesar {jumlah} jatuh tempo {jatuh_tempo}. Terima kasih.',
    ];

    public static function ambil(string $kunci, mixed $bawaan = null): mixed
    {
        $semua = Cache::remember('hilwa:settings', 300, fn () => self::query()->pluck('nilai', 'kunci')->all());
        if (array_key_exists($kunci, $semua)) {
            $nilai = $semua[$kunci];

            return is_array($nilai) && array_key_exists('v', $nilai) ? $nilai['v'] : $nilai;
        }

        return $bawaan ?? (self::BAWAAN[$kunci] ?? null);
    }

    public static function simpan(string $kunci, mixed $nilai): void
    {
        self::query()->updateOrCreate(['kunci' => $kunci], ['nilai' => ['v' => $nilai]]);
        Cache::forget('hilwa:settings');
        activity('pengaturan')->withProperties(['kunci' => $kunci])->log('Pengaturan diubah: '.$kunci);
    }
}
