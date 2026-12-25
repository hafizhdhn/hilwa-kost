<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Cache;

class Setting extends Model
{
    public const CREATED_AT = null;

    protected $primaryKey = 'kunci';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $fillable = ['kunci', 'nilai', 'updated_by'];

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
        'template_push' => 'Pengingat Hilwa Kost: {kamar} ({nama}) {jumlah}, jatuh tempo {jatuh_tempo} ({sisa_hari}).',
        'template_telat' => 'Belum bayar: {kamar} ({nama}) {jumlah}, telat {hari_telat} hari (jatuh tempo {jatuh_tempo}).',
        'template_wa' => 'Assalamualaikum {nama}, mengingatkan pembayaran {kamar} {usaha} sebesar {jumlah} jatuh tempo {jatuh_tempo}. Terima kasih.',
    ];

    public function pengubah(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public static function ambil(string $kunci, mixed $bawaan = null): mixed
    {
        $semua = Cache::memo()->remember('hilwa:settings', 300, fn () => self::query()->pluck('nilai', 'kunci')->all());
        if (array_key_exists($kunci, $semua)) {
            $nilai = $semua[$kunci];

            return is_array($nilai) && array_key_exists('v', $nilai) ? $nilai['v'] : $nilai;
        }

        return $bawaan ?? (self::BAWAAN[$kunci] ?? null);
    }

    public static function lupakan(): void
    {
        Cache::memo()->forget('hilwa:settings');
    }

    public static function simpan(string $kunci, mixed $nilai): void
    {
        self::query()->updateOrCreate(['kunci' => $kunci], ['nilai' => ['v' => $nilai], 'updated_by' => auth()->id()]);
        self::lupakan();
        activity('pengaturan')->withProperties(['kunci' => $kunci])->log('Pengaturan diubah: '.$kunci);
    }
}
